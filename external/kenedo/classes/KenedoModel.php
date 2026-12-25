<?php

/**
 * Class KenedoModel We all love KenedoModel
 */
class KenedoModel {

	/**
	 * @var string $componentName Component that handles tasks on the data of the model. Set it unless the model uses a KenedoEntity
	 * @see KenedoModel::getModel(), KenedoModel::__construct()
	 */
	public $componentName = '';

	/**
	 * @var string|null $recordClassName Memo for getRecordClass() - the generated record class
	 * getRecord()/getRecords() hydrate into, 'stdClass' when the model has none, null until resolved.
	 * @see KenedoModel::getRecordClass()
	 */
	protected $recordClassName = null;

	/**
	 * @var KenedoModel[] $instances Array holding all singleton instances of the KenedoModels
	 * @see KenedoModel::getModel()
	 */
	static $instances;

	/**
	 * Memo-cached values for getPropertyObject
	 * @see KenedoModel::getPropertyObject()
	 * @var string[]
	 */
	protected static $memoPropertyClassNames = array();

	/**
	 * Memo for propertyOwnsFiles(), as [property class name => bool].
	 * @see KenedoModel::propertyOwnsFiles
	 * @var bool[]
	 */
	protected static $memoFileOwningProperties = array();

	protected $memoGetProperties = array();

	/**
	 * Will be set during getRecord and getRecords
	 * @see KenedoModel::getRecord, KenedoModel::getRecords
	 * @var string Language to use for getRecords and getRecord (format de-DE)
	 */
	public $languageTag = '';

	/**
	 * Holds data about old and new IDs during the copy process, as
	 * [modelName][oldId] => newId.
	 *
	 * Every entry is recorded TWICE - once under the model's current name ('questions') and once
	 * under its legacy `admin`-prefixed name ('adminquestions'). @see recordCopyId for why.
	 *
	 * @var array
	 */
	static public $copyIds = array();

	/**
	 * The records a cascading delete is currently taking down, as [modelName][id] => true.
	 *
	 * WHAT IT IS FOR. Every canDelete() in this codebase refuses a record that something still
	 * points at - a page that still has questions, an answer a rule still names, a calculation an
	 * override still uses. Those refusals are right for a single delete and wrong for a cascade,
	 * where the thing pointing at the record is ITSELF on its way out in the same operation. A
	 * cascade that ignored them wholesale would be unsafe (it would happily delete something another
	 * product still uses); one that honoured them all could never start.
	 *
	 * So a cascade declares its full plan up front, and each canDelete() asks of every blocker it
	 * finds: are you in the plan too? A blocker inside the plan is not a reason to stop - it is
	 * simply a record that gets deleted first. A blocker OUTSIDE the plan is a real refusal and
	 * still travels, which is exactly what keeps a shared record from being taken down with the
	 * product that happens to reference it.
	 *
	 * Same shape and same double-spelling as $copyIds - the copy operation's cross-cutting state -
	 * because it is the same kind of thing: facts about the operation in progress that the models
	 * taking part in it need to see. @see beginDeletionScope, @see isBeingDeleted
	 *
	 * @var array
	 */
	static protected $deletionScope = array();

	/**
	 * Declares what a cascading delete is about to remove, so canDelete() can tell an internal
	 * reference from an external one. @see $deletionScope
	 *
	 * Nesting is NOT supported and is refused rather than merged: two overlapping scopes would each
	 * end the other's, and the second one to finish would run with no scope at all - silently
	 * turning the rest of a cascade back into a set of single deletes.
	 *
	 * ALWAYS pair with endDeletionScope() in a finally block. A scope left standing would make
	 * later, unrelated deletes in the same request skip refusals they must honour.
	 *
	 * @param array $idsByModel [modelName => int[]], model names in either spelling
	 * @return void
	 * @throws KenedoSystemException if a scope is already active
	 */
	public static function beginDeletionScope(array $idsByModel) {

		if (self::$deletionScope) {
			throw KenedoSystemException::logged('A deletion scope is already active. Nesting them is not supported - see KenedoModel::$deletionScope.');
		}

		foreach ($idsByModel as $modelName => $ids) {

			$name = self::normaliseScopeName($modelName);

			foreach ($ids as $id) {

				self::$deletionScope[$name][(int)$id] = true;

				// Both spellings, for the same reason recordCopyId() writes both: callers reach us
				// with whatever name their vintage of the code used. @see recordCopyId
				if (strpos($name, 'admin') !== 0) {
					self::$deletionScope['admin'.$name][(int)$id] = true;
				}

			}

		}

	}

	/**
	 * Ends the active deletion scope. Safe to call when there is none.
	 * @return void
	 */
	public static function endDeletionScope() {
		self::$deletionScope = array();
	}

	/**
	 * Whether a cascading delete has declared a scope right now.
	 *
	 * For code that wants to establish one only if it is not already inside somebody else's - a
	 * pre-flight check that both an outer delete and a standalone preview call, say. Since nesting
	 * is refused, asking first is how such a helper stays callable from both.
	 *
	 * @return bool
	 */
	public static function isDeletionScopeActive() {
		return (bool)self::$deletionScope;
	}

	/**
	 * Whether a record is part of the cascading delete currently in progress - i.e. whether a
	 * reference to it may be ignored because the referring operation is taking it down anyway.
	 *
	 * Answers false whenever no cascade is running, which is what makes it safe to call from any
	 * canDelete(): outside a cascade every blocker stays a blocker.
	 *
	 * @param string     $modelName Model name or model class name, either spelling
	 * @param int|string $id
	 * @return bool
	 */
	public static function isBeingDeleted($modelName, $id) {

		if (!self::$deletionScope || empty($id)) {
			return false;
		}

		return isset(self::$deletionScope[self::normaliseScopeName($modelName)][(int)$id]);

	}

	/**
	 * Convenience for the "does anything still point at me" checks in canDelete(): given the IDs a
	 * check turned up, returns the first one that is NOT part of the cascading delete in progress,
	 * or NULL when every one of them is (or when there are none).
	 *
	 * The point of returning the survivor rather than a boolean is that the caller's existing
	 * `if ($result)` reads the same as it did before scopes existed.
	 *
	 * @param array  $ids       IDs found by the check
	 * @param string $modelName Model those IDs belong to, either spelling
	 * @return int|null
	 */
	protected function firstIdNotBeingDeleted($ids, $modelName) {

		foreach ($ids as $id) {
			if (!self::isBeingDeleted($modelName, $id)) {
				return (int)$id;
			}
		}

		return NULL;

	}

	/**
	 * Reduces anything that names a model - 'ConfigboxModelQuestions', 'adminquestions',
	 * 'questions' - to one lowercase key, so callers need not know which spelling this side wants.
	 *
	 * @param string $modelName
	 * @return string
	 */
	protected static function normaliseScopeName($modelName) {

		$name = (string)$modelName;

		// A class name carries the framework prefix ('ConfigboxModelQuestions'); a model name does
		// not. getModelName() cuts at 'Model' for the same reason.
		$position = strpos($name, 'Model');

		if ($position !== false) {
			$name = substr($name, $position + 5);
		}

		return strtolower($name);

	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '';
	}

	/**
	 * @return string Name of the table's primary key
	 */
	function getTableKey() {
		return '';
	}

	/**
	 * The entity this model manages, as a stable, singular, kebab-case name.
	 *
	 * This is the PUBLIC identity of the entity: it names the generated record class and JSON
	 * schema, and it is what a schema's "$id" URL contains. It deliberately does not follow the
	 * model's file name, because those carry historical baggage - an "admin" prefix that reflects
	 * which side of the app first needed the model, a plural, and in a few cases pre-CB4
	 * vocabulary. "tax-class" is the entity; "admintaxclasses" is just where its model happens to
	 * live. The model class and table are kept alongside as reference metadata in the generated
	 * artifacts, so nothing is lost by not naming files after them.
	 *
	 * Treat a name here as a published identifier: renaming one changes a generated class name and
	 * a schema URL, so pick it once and keep it.
	 *
	 * Return '' to opt a model out of type generation entirely (the default). Models that
	 * implement their own getRecord()/getRecords() rather than the property-driven ones should
	 * stay opted out, since their records do not follow the property definitions.
	 *
	 * @return string Singular kebab-case entity name, or '' to skip this model
	 */
	function getEntityName() {
		return '';
	}

	/**
	 * Which scope AREA this entity belongs to - which of catalog / store / customers / orders /
	 * conversations a token needs a read or write scope in to touch it. NULL means "use the central
	 * map" (ConfigboxApiTokenHelper::getEntityAreas()), which is right for every stock model.
	 *
	 * A CUSTOMIZATION model that opts into the API with getEntityName() should override this when its
	 * records are not catalog content: the central map falls back to `catalog` for an entity it does
	 * not know, so a custom model holding customer data would otherwise be readable by any catalog
	 * token. Return one of ConfigboxApiTokenHelper::AREA_*.
	 *
	 * @return string|null
	 */
	function getApiArea() {
		return null;
	}

	/**
	 * Which entity API operations this entity supports. The full set by default; a model narrows it
	 * where an operation makes no sense for the entity's nature - the settings and store records are
	 * SINGLETONS (one row, seeded at install), so creating a second or deleting the one would not be
	 * an authorization question but a shape violation.
	 *
	 * Enforced in ConfigboxEntityApiHelper (the shared layer, so HTTP and MCP agree) and read by
	 * ConfigboxOpenApiHelper so the served document only advertises what the API answers.
	 *
	 * @return string[] Any of 'list', 'read', 'create', 'update', 'delete'
	 */
	function getApiOperations() {
		return array('list', 'read', 'create', 'update', 'delete');
	}

	/**
	 * Record keys a getRecord() OVERRIDE adds imperatively, so type generation can declare what the
	 * select list cannot show it. Almost always empty: a property definition is the right home for a
	 * record key, and this exists only for legacy augmentation that predates the type system
	 * (ConfigboxModelShopData's `shopcountry`). The values are treated as strings.
	 *
	 * @return array<string, string> Key name => one-line description for the generated artifacts
	 */
	function getAugmentedRecordKeys() {
		return array();
	}

	/**
	 * The product whose questions, answers and calculations a rule or a calculation ON THIS RECORD may
	 * refer to - the scope the rule editor lists, the calculation picker filters by, and the entity
	 * API validates references against.
	 *
	 * ONE DECLARATION, READ BY ALL THREE. Before this, the rule template, the calculation template and
	 * the API each derived the product on their own, and each knew only the two records that carried
	 * rules at the time (a question via its page, an answer via its question). Any other record got
	 * product 0: the rule editor opened with no questions, the calculation picker dropped its product
	 * filter and offered EVERY product's calculations, and the API stored rules unchecked. A model
	 * that carries a rule or a calculation and is neither a question nor an answer overrides this, or
	 * carries a plain `product_id`, which the default reads.
	 *
	 * @param object|null $data The record - loaded, or as posted (a create has no stored record yet)
	 * @return int The product id, or 0 when the record has no product scope
	 */
	function getRuleScopeProductId($data) {

		if (is_object($data) && !empty($data->product_id)) {
			return (int) $data->product_id;
		}

		return 0;

	}

	/**
	 * A one-line, operator-readable name for a record, for a refusal that has to say what stands in
	 * the way - "referenced in the rule of <this>". The default is the model name and the id, which
	 * is true but not helpful; a model with a title says what a human would.
	 *
	 * Takes the id, or the record itself - the latter for a record that is already gone, which is
	 * exactly when a log line about it is written.
	 *
	 * @param int|object $record The id, or the loaded record
	 * @return string
	 */
	function describeRecord($record) {
		$id = is_object($record) ? $record->{$this->getTableKey()} : $record;
		return $this->getModelName().' ID '.intval($id);
	}

	/**
	 * Returns a nested array with infos about where records of that type are used
	 *
	 * Example:
	 *
	 * $usageInfo = array(
	 *		'componentName' => array(
	 *			'modelName'=> array(
	 *				array(
	 *					'titleField'	=> 'Name of the property that names the record',
	 *					'fkField'		=> 'Name of the property that holds the foreign key value',
	 *					'controller'	=> 'Name of the controller dealing with the type of record',
	 *					'name'			=> 'Description of the field using the entry. E.g. Element weight calculation',
	 *				),
	 *			),
	 *		),
	 *	);
	 *
	 * @return array
	 */
	function getRecordUsageInfo() {
		return array();
	}

	/**
	 *
	 * Gets you a singleton instance of a model. $className follows a convention that indicates the location of the
	 * model's class file (location can be specified with $path if necessary).
	 *
	 * Convention:
	 * ConfigboxModelName - Configbox brings you in the right component's model folder, Model does nothing, Name get's
	 * the filename. Looks into the custom model folder when a system model is not found.
	 *
	 * @param string $className
	 * @param string $path
	 *
	 * @throws Exception if $className is empty or just containing whitespace
	 * @throws Exception if the requested model cannot be found
	 *
	 * @return KenedoModel $model A KenedoModel subclass object
	 *         Call sites get the concrete class instead - see helpers/php_storm_meta/.phpstorm.meta.php
	 *
	 * @see InterfaceKenedoPlatform::getComponentDir(), KenedoPlatform::p()->getDirCustomization()
	 *
	 */
	static function getModel($className, $path = '') {

		// Legacy, remove with 2.7 for old client method (frontend made it load from components frontend folder, backend from backend - ignored in 2.6.0)
		if ($path == 'frontend' || $path == 'backend') {
			KLog::logLegacyCall('Method no longer uses frontend and backend as $path parameter. Use path to model file instead if necessary.');
			$path = '';
		}

		// Model names that were retired, and the class each one resolves to now. Customization code and
		// frozen migration scripts still ask by the old name and keep working through this rewrite; every
		// hit is logged so the callers stay findable.
		//
		// Keyed lowercase and looked up lowercase because class names are case-insensitive in PHP - a
		// caller may pass the old name in any case, and the CamelCase rename of the stock models must not
		// make these aliases miss.
		//
		// Keep this a table rather than a run of literal assignments: PhpStorm traces a literal assigned to
		// $className into the `new $className` below and unions every one of them into getModel()'s return
		// type, which drowns the .phpstorm.meta.php mapping that gives call sites their real model class.
		// @see helpers/php_storm_meta/.phpstorm.meta.php
		static $legacyClassNames = array(
			// Legacy, remove with 2.7
			'cbcheckoutmodelorder' => array('ConfigboxModelOrderRecord', 'Model CbcheckoutModelOrder is now called ConfigboxModelOrderRecord'),
			'configboxmodelgrandorder' => array('ConfigboxModelCart', 'Model ConfigboxModelGrandorder is now called ConfigboxModelCart'),
			'configboxmodelorder' => array('ConfigboxModelCartPosition', 'Model ConfigboxModelOrder is now called ConfigboxModelCartPosition'),
			// ConfigBox 4: the option/answer split was collapsed into a single answers model. The three
			// former models all resolve to ConfigboxModelAnswers. See docs/customization/migration-to-cb4/
			// for how to update your code.
			'configboxmodeladminoptions' => array('ConfigboxModelAnswers', 'Models Adminoptions/Adminoptionassignments/Adminxrefelementoptions were merged into ConfigboxModelAnswers in ConfigBox 4. Update your customization code - see docs/customization/migration-to-cb4/.'),
			'configboxmodeladminoptionassignments' => array('ConfigboxModelAnswers', 'Models Adminoptions/Adminoptionassignments/Adminxrefelementoptions were merged into ConfigboxModelAnswers in ConfigBox 4. Update your customization code - see docs/customization/migration-to-cb4/.'),
			'configboxmodeladminxrefelementoptions' => array('ConfigboxModelAnswers', 'Models Adminoptions/Adminoptionassignments/Adminxrefelementoptions were merged into ConfigboxModelAnswers in ConfigBox 4. Update your customization code - see docs/customization/migration-to-cb4/.'),
			// ConfigBox 4: the "element" entity was renamed to "question".
			'configboxmodeladminelements' => array('ConfigboxModelQuestions', 'Model ConfigboxModelAdminelements was renamed to ConfigboxModelQuestions in ConfigBox 4 (element->question). Update your customization code - see docs/customization/migration-to-cb4/.'),
		);

		$legacyKey = strtolower($className);

		if (isset($legacyClassNames[$legacyKey])) {
			KLog::logLegacyCall($legacyClassNames[$legacyKey][1]);
			$className = $legacyClassNames[$legacyKey][0];
		}

		// Abort in case $className is empty
		if (trim($className) == '') {
			$logMessage = 'KenedoModel::getModel called with empty className parameter';
			$identifier = KLog::log($logMessage, 'error');
			$publicMessage = 'KenedoModel::getModel called with empty className parameter. See error log file (Identifier: '.$identifier.').';
			throw new Exception($publicMessage);
		}

		// SHIM - the admin prefix was removed from all model class names (ConfigboxModelAdminProducts
		// is ConfigboxModelProducts now, ConfigboxModelAdminReviews folded into ConfigboxModelReviews).
		// Customization code and frozen migration scripts still ask for the old names by string, and
		// they keep working through this rewrite. Logged once per name so the callers are findable;
		// new code uses the new names.
		//
		// The prefix was never reserved for the stock models, though: a customization is free to call
		// its own model ConfigboxModelAdminfoo (models/adminfoo.php in the customization folder), and
		// rewriting THAT name sends the lookup to a models/foo.php nobody ever wrote. So a name that
		// resolves to a model file of its own is left alone. The former stock names are the exception,
		// and rewritten regardless: while the stock admin* files existed they always won over a
		// customization file of the same name, so such a file is a dead copy - typically of the stock
		// model as it was years ago - and must not come alive now that the stock file has moved.
		// (A name that already has its instance is such a model of its own; no need to look again.)
		if (isset(self::$instances[$className]) == false && preg_match('/^ConfigboxModelAdmin(\w+)$/i', $className, $shimMatch)) {

			$isFormerStockName = in_array(strtolower($shimMatch[1]), self::getFormerAdminModelBases());

			if ($isFormerStockName || self::findModelFile($className) === '') {

				$shimmed = 'ConfigboxModel'.ucfirst($shimMatch[1]);

				static $shimLogged = array();
				if (empty($shimLogged[$className])) {
					$shimLogged[$className] = true;
					KLog::log('Deprecated model class name "'.$className.'" requested - served "'.$shimmed.'". Update the caller; the admin prefix is gone.', 'deprecated');
				}

				$className = $shimmed;

			}

		}

		if (!isset(self::$instances[$className])) {

			// MERGELECACY - any com_cbcheckout is overwritten to com_configbox - logging is done later in this method
			$component = self::getComponentFromModelClassName($className);

			// Overwrite $path to get the file from either customization or system
			if ($path == '') {
				$path = self::findModelFile($className);
			}

			// Abort if the model file cannot be found anywhere
			if (!is_file($path)) {
				$logMessage = 'Model file for class "'.$className.'" not found in path "'.$path.'".';
				$identifier = KLog::log($logMessage, 'error');
				$publicMessage = 'Model file for class "'.$className.'" not found. See error log file (Identifier: '.$identifier.').';
				throw new Exception($publicMessage);
			}

			// Load the model file, unless the class is there (a store's system_overrides/ may have defined the class at boot: loading core's as well would be fatal)
			if (class_exists($className, false) == false) {
				require_once($path);
			}

			// MERGELECACY - The model's class name may still use CbcheckoutModel, offer temporary backwards compatibility and log
			if (class_exists($className) == false) {
				$legacyClassName = str_replace('ConfigboxModel','CbcheckoutModel',$className);
				if (class_exists($legacyClassName)) {
					$className = $legacyClassName;
					KLog::logLegacyCall('Change custom class names in customization/models from CbcheckoutModel... into ConfigboxModel.. and update any KModel::getModel calls');
				}
			}

			// Finally store the object
			self::$instances[$className] = new $className($component);

		}

		return self::$instances[$className];

	}

	/**
	 * The component a model class belongs to, going by the class name's prefix (ConfigboxModelFoo is
	 * com_configbox).
	 *
	 * @param string $className
	 * @return string
	 */
	protected static function getComponentFromModelClassName($className) {

		$component = 'com_' . strtolower( substr($className, 0, strpos($className, 'Model') ) );

		// MERGELECACY - any com_cbcheckout is overwritten to com_configbox
		if ($component == 'com_cbcheckout') {
			$component = 'com_configbox';
		}

		return $component;

	}

	/**
	 * Where the file of a model class is, going by the naming convention: the component's models folder
	 * first, the customization's models folder second. The one place that decides this - getModel() loads
	 * from it, and its admin-prefix shim asks it whether a requested name is a model in its own right.
	 *
	 * @param string $className
	 * @return string Full path to the model file, empty string if neither folder has one
	 */
	protected static function findModelFile($className) {

		$modelFileName = strtolower( substr($className, strpos($className, 'Model') + 5 ) ) . '.php';

		$regularPath = KenedoPlatform::p()->getComponentDir(self::getComponentFromModelClassName($className)) .'/models/'. $modelFileName;
		if (is_file($regularPath)) {
			return $regularPath;
		}

		$customPath = KenedoPlatform::p()->getDirCustomization() .'/models/'. $modelFileName;
		if (is_file($customPath)) {
			return $customPath;
		}

		return '';

	}

	/**
	 * File bases (class name minus "ConfigboxModelAdmin", lowercase) of the stock models that carried the
	 * admin prefix on the day it was removed.
	 *
	 * Two things depend on knowing exactly which names were the component's own: getModel() keeps
	 * serving them through its shim no matter what a customization folder holds, and
	 * getLegacyCustomizationAliases() offers 'admin'.<base> as a legacy property-customization file
	 * name for precisely these models. A closed list on purpose: "anything starting with admin" would
	 * also claim names that customizations made up for themselves.
	 *
	 * Names that were gone BEFORE that day (adminelements, adminoptions, adminlistings, ...) are not
	 * here: getModel() has its $legacyClassNames table for them, and the models they were merged into
	 * name them in their own getLegacyCustomizationAliases().
	 *
	 * @return string[]
	 */
	static function getFormerAdminModelBases() {
		return array(
			'answers', 'calccodes', 'calcformulas', 'calcmatrices', 'calculations', 'cities', 'config',
			'connectors', 'counties', 'countries', 'currencies', 'customergroups', 'customers', 'dashboard',
			'examples', 'languages', 'lists', 'mvcmaker', 'notifications', 'orders', 'orderslip', 'pages',
			'paymentmethods', 'payments', 'platformgroups', 'postinstall', 'productdetailpanes',
			'productlistassignments', 'products', 'producttree', 'questions', 'ralcolors', 'reviews',
			'salutations', 'shippers', 'shippingmethods', 'shopdata', 'states', 'taxclasses', 'templates',
			'userfields', 'zones',
		);
	}

	/**
	 * @param string $component
	 *
	 * @throws Exception if $component parameter is empty
	 */
	function __construct($component = '') {

		if (empty($component)) {
			$logMessage = 'Model constructor called without an empty $component parameter.';
			$identifier = KLog::log($logMessage, 'error');
			$publicMessage = 'A system error occured. (Identifier: '.$identifier.').';
			throw new Exception($publicMessage);
		}

		// Set the component name
		$this->componentName = $component;

	}

	/**
	 * Returns the class name of the child model (if the model actually has children)
	 * @return string
	 */
	function getChildModel() {
		return '';
	}

	/**
	 * Returns the name of the foreign key property (connecting the child model with the parent)
	 * @return string
	 */
	function getChildModelForeignKey() {
		return '';
	}

	/**
	 * Everything whose records BELONG to a record of this model, read off the metadata that already
	 * describes it. This is the model's composition, and nothing here is a second declaration of it.
	 *
	 * TWO SOURCES, because the framework has always had two ways of saying the same thing:
	 *
	 *  - `getChildModel()` / `getChildModelForeignKey()` - one child model per model, the link
	 *    `copy()` recurses down and `getExportData()` carries;
	 *  - every property that owns records, which in stock means `childentries` - a product's detail
	 *    panes, a question's answers. @see KenedoProperty::getChildRelation
	 *
	 * WHY THIS EXISTS RATHER THAN A LIST SOMEWHERE. A cascade walking the graph used to restate it:
	 * `ConfigboxProductDeleteHelper` carried a hand-written table of models, parents and foreign keys
	 * that had to be kept in step with the models by hand, and a customization adding a child list to
	 * a product was invisible to it - the rows stayed behind, or the delete failed on their foreign
	 * key. Asking the metadata means the graph has ONE description, the one the models already give
	 * copy and export.
	 *
	 * The order is deliberate and callers may rely on it: the child model first, then the properties
	 * in form order.
	 *
	 * @return array[] [['model'=>string, 'foreignKey'=>string, 'label'=>string, 'source'=>string], …]
	 *   'foreignKey' is a PROPERTY name on the child model, 'source' says which declaration it came
	 *   from ('childModel' or the property name), for messages.
	 * @throws KenedoSystemException if a declared child model names no foreign key
	 */
	function getChildRelations() {

		$relations = array();

		$childModelName = $this->getChildModel();

		if ($childModelName) {

			$foreignKey = $this->getChildModelForeignKey();

			// The same misconfiguration copy() refuses on, refused here as well - a child model with
			// no key back to its parent cannot be collected, and answering "no children" would let a
			// cascade quietly leave them behind.
			if (empty($foreignKey)) {
				throw KenedoSystemException::logged('Model '.get_class($this).' declares child model "'.$childModelName.'" but no child model foreign key. Check getChildModelForeignKey().');
			}

			$relations[] = array(
				'model'      => $childModelName,
				'foreignKey' => $foreignKey,
				'label'      => '',
				'source'     => 'childModel',
			);

		}

		foreach ($this->getProperties() as $propertyName => $property) {

			$relation = $property->getChildRelation();

			if (!$relation) {
				continue;
			}

			$relation['source'] = $propertyName;

			$relations[] = $relation;

		}

		return $relations;

	}

	/**
	 * Returns a normalized object with the relevant record data coming in via a HTTP request. Each model's property
	 * reads from the HTTP request and adds the sanitized value/values to the right object properties.
	 *
	 * The shape is the entity's WRITE shape, documented by the generated ConfigboxWrite* class
	 * (generated/records/write/) - concrete models narrow the return via their class-level @method
	 * tag, like getRecord() does with the ConfigboxRecord* classes.
	 *
	 * @return object Record data collected by KenedoProperties
	 */
	function getDataFromRequest() {

		$data = new stdClass();

		$properties = $this->getProperties();

		foreach ($properties as $property) {
			$property->getDataFromRequest($data);
		}

		return $data;
	}

	/** @var string[] What the person who saves has to know although the record was stored */
	protected $storeNotices = array();

	/**
	 * Leaves a sentence for the person who saves the record: it was stored, but not all of it as entered.
	 * The back office shows it after saving (`meta.notices` of the store task's answer). An API client sees
	 * the same in the record it gets back.
	 *
	 * @param string $text Plain text, in the person's language
	 */
	public function addStoreNotice($text) {
		$this->storeNotices[] = (string) $text;
	}

	/**
	 * @return string[] The sentences since the last call
	 */
	public function takeStoreNotices() {
		$notices = $this->storeNotices;
		$this->storeNotices = array();
		return $notices;
	}

	/**
	 * Used for appending or auto-filling data before validation and storing
	 *
	 * A property that cannot prepare the data throws. Note that the old `false` return was read by
	 * nobody - KenedoController::store() discarded it - so a property refusing here was silently
	 * ignored and the save went ahead on data it had just said was unusable.
	 *
	 * @param object $data
	 * @return true
	 * @throws KenedoValidationException if a property refuses the data it was given
	 */
	function prepareForStorage($data) {

		$properties = $this->getProperties();
		foreach ($properties as $property) {

			$response = $property->prepareForStorage($data);

			if ($response === false) {
				throw KenedoValidationException::forProperty($property, KText::sprintf('The value for %s could not be prepared for storage.', $property->getPropertyDefinition('label', $property->propertyName)));
			}

		}

		return true;
	}

	/**
	 * Checks the data, THROWING one exception that carries every bad field when it is not acceptable.
	 *
	 * Aggregating rather than stopping at the first problem is deliberate: an operator should not fix
	 * one field, save, and only then be told about the next.
	 *
	 * @param object $data The normalized data object
	 * @param string $context A string you can use in overrides that you can use to validate differently. OFC only useful if your code calls this method directly.
	 * @return true
	 * @throws KenedoValidationException carrying one issue per field that was refused
	 * @see docs/migration-to-cb4/exceptions-and-validation.md
	 */
	function validateData($data, $context = '') {

		$properties = $this->getProperties();

		$failure = null;

		foreach ($properties as $property) {

			if ($property->applies($data) == false) {
				continue;
			}

			try {

				$response = $property->check($data);

				// A custom property type may still answer false instead of throwing. It is a refusal
				// either way, but one with no reason attached - which is exactly the shape this whole
				// conversion set out to remove, so it becomes a message that says as much rather than
				// a silently accepted save.
				if ($response !== true) {
					throw KenedoValidationException::forProperty($property, KText::sprintf('Field %s reported failed validation but gives no error message.', $property->getPropertyDefinition('label', $property->propertyName)));
				}

			}
			catch (KenedoValidationException $e) {

				// Keep going: a save should report every field that is wrong, not just the first one
				// the operator would then have to fix before learning about the second.
				if ($failure === null) {
					$failure = $e;
				}
				else {
					$failure->absorb($e);
				}

			}

		}

		if ($failure !== null) {
			throw $failure;
		}

		return true;

	}

	function isInsert($data) {
		return ( empty($data->{$this->getTableKey()}) );
	}

	/**
	 * Builds a refusal against one of this model's own fields.
	 *
	 * Model-level checks know things a single property cannot - that this question type needs at
	 * least two answers, that this SEF segment is taken by another product - but the operator still
	 * has to be told WHERE to fix it. Naming the property keeps a model's own refusals as
	 * form-addressable as a property's, instead of degrading to a sentence with no field attached.
	 *
	 * Pass an empty $propertyName for a refusal that genuinely belongs to no single field.
	 *
	 * @param string $propertyName Property the message belongs to, '' if none
	 * @param string $message Localized, operator-readable reason
	 * @return KenedoValidationException ready to throw
	 */
	protected function refuse($propertyName, $message) {

		if ($propertyName !== '') {

			$properties = $this->getProperties();

			if (isset($properties[$propertyName])) {
				return KenedoValidationException::forProperty($properties[$propertyName], $message);
			}

		}

		return new KenedoValidationException($message);

	}

	/**
	 * Stores the base record of the model and its properties. It will set $data's primary key value if it was an insert
	 *
	 * Reports a failure by THROWING. A refusal the caller can fix - a field left empty, a unique
	 * value already taken - arrives as a KenedoValidationException carrying the field; anything else
	 * as a KenedoSystemException whose detail is in the log rather than in the message.
	 *
	 * @param object $data
	 * @return true
	 * @throws KenedoValidationException if the data was refused
	 * @throws KenedoSystemException if the write failed for a reason the caller cannot act on
	 * @see docs/migration-to-cb4/exceptions-and-validation.md
	 */
	function store($data) {

		// A regional sales manager writes their own sales partners' records only, and not every
		// field of those. Refuses by throwing; nothing happens for other users and other tables.
		ConfigboxCommerce2ManagerScope::assertMayStore($this, $data);

		try {

			$db = KenedoPlatform::getDb();

			$db->startTransaction();

			// Figure out if we're dealing with an insert or an update
			$isInsert = $this->isInsert($data);

			// Prepare the base data
			$baseData = new stdClass();
			$properties = $this->getProperties();
			foreach ($properties as $property) {
				$keys = $property->getDataKeysForBaseTable($data);
				foreach ($keys as $key) {

					if (!property_exists($data, $key)) {
						throw KenedoSystemException::logged('Property '.$this->getModelName().':'.$property->propertyName.' says key "'.$key.'" is for base table, but is not set. Full data object is '.var_export($data, true));
					}

					$value = $data->{$key};

					// A field that was not posted arrives as NULL (getDataFromRequest's convention for
					// "absent"). For a NOT-nullable column the historical sql_mode='' connection
					// coerced that to the column's implicit default with a warning; the connection is
					// strict now and would refuse the row. Keep the historical OUTCOME - declared
					// default, else type-appropriate empty - while strictness still catches genuinely
					// invalid values. Nullable columns keep their NULL: absent means NULL there.
					if ($value === null && !$property->getNullable()) {

						$declaredDefault = $property->getPropertyDefinition('default', null);

						if (is_scalar($declaredDefault)) {
							$value = $declaredDefault;
						}
						else {
							$value = preg_match('/int|decimal|float|double/i', (string) $property->getDataType()) ? 0 : '';
						}

					}

					$baseData->{$key} = $value;
				}
			}

			// A property limited to OTHER platforms still owns a real column here, and this keeps the
			// INSERT valid without it: the filtered-out column-kind properties contribute their
			// DECLARED default, with the same fallback the posted-as-NULL path above uses - NULL for
			// a nullable column, 0 for a numeric one, '' otherwise.
			//
			// These columns are typically NOT NULL without a DB default, and the connection runs
			// strict sql_mode (see KenedoDatabase::connect()) - an INSERT omitting one is refused
			// with "Field '...' doesn't have a default value", error 1364. Historically the
			// connection ran sql_mode = '' and MySQL silently stored implicit defaults, which is why
			// this never surfaced. The fill stores the DECLARED default rather than MySQL's implicit
			// one, which is also the semantically right value. UPDATEs need nothing: an omitted
			// column is left untouched.
			foreach ($this->getPropertiesForAllPlatforms() as $name => $platformProperty) {

				if (isset($properties[$name]) || $platformProperty->getStorageKind() !== 'column') {
					continue;
				}

				if (!property_exists($baseData, $name)) {
					$this->setDeclaredDefault($baseData, $platformProperty);
				}

			}

			$db->insertObject($this->getTableName(), $baseData, $this->getTableKey());

			$id = $baseData->{$this->getTableKey()};
			$data->{$this->getTableKey()} = $id;
			
			// Loop through the entity fields and call their store method
			$properties = $this->getProperties();
			foreach ($properties as $property) {

				// As in copy(): a property that cannot store its data throws, and the rollback belongs
				// to the catch block. Rolling back here as well would pop two savepoints for one level.
				$response = $property->store($data);

				if ($response === false) {
					throw KenedoSystemException::logged('Storing property '.get_class($this).'\\'.$property->propertyName.' failed. It returned false and raised no exception, so there is no reason to report beyond whatever it logged itself.');
				}

			}
			
			// Record data is never cached, so there is nothing to drop for THIS model. What does need
			// dropping is the assignment lookups, which memoize id-to-id relations for the request: a
			// question that just moved to another page, or was just published, would otherwise keep
			// answering with where it used to belong for the rest of this request. Only writes to a
			// table those relations are derived from cost anything.
			ConfigboxAssignmentsHelper::forgetForTable($this->getTableName());
			KenedoPropertyTranslatable::forget();

			$this->afterStore($id, $isInsert);

			$db->commitTransaction();

			KenedoObserver::triggerEvent('onAfterStoreRecord', array($this->getModelName(), $data));

			return true;

		}
		catch (KenedoValidationException $e) {

			// A refusal keeps its identity through store() as well. Flattening it into `false` plus a
			// string is what made a fixable problem indistinguishable from a broken system, and the
			// caller cannot tell the two apart after the fact. Deliberately not logged as an error.
			$db = KenedoPlatform::getDb();
			$db->rollbackTransaction();
			throw $e->addContext('save of '.$this->getModelName());

		}
		catch (KenedoSystemException $e) {

			// Already logged where it was raised, with the detail. Rolling back and rethrowing keeps
			// the identifier the operator would quote intact.
			$db = KenedoPlatform::getDb();
			$db->rollbackTransaction();
			throw $e->addContext('save of '.$this->getModelName());

		}
		// Throwable, not Exception: an Error must roll back too, or this level's savepoint is left on
		// the stack and every enclosing rollback pops the wrong one.
		catch (Throwable $e) {

			$db = KenedoPlatform::getDb();
			$db->rollbackTransaction();

			// Raw failures become a system exception so the layers above have a type to branch on. The
			// caller used to get `false` here, which said nothing, so every caller assumed the worst
			// and said so - which was right about half the time and unhelpful the rest.
			throw KenedoSystemException::fromException($e, 'Storing a record of model "'.get_class($this).'"');

		}

	}

	/**
	 * "Soft abstract" function that you can override to do further processing after regular storage completed.
	 * You can rely on that the "base" method does no processing, so no need for any parent::afterStore() stuff.
	 *
	 * It runs inside store()'s transaction, so THROWING from here rolls the whole save back. Throw a
	 * KenedoValidationException if the caller can fix what you found, a KenedoSystemException if not.
	 *
	 * @param int $id ID of the record that was updated
	 * @param boolean $wasInsert Whether the storage was an update or insert
	 * @return bool
	 * @throws KenedoValidationException if the stored data turns out not to be acceptable after all
	 */
	function afterStore($id, $wasInsert) {
		return true;
	}

	/**
	 * Copies a record and everything hanging off it, recursing into child models.
	 *
	 * Reports a failure by THROWING, and the type says whose problem it is: a
	 * KenedoValidationException or an ERROR_COPY_NOT_POSSIBLE code is the operator's to fix, a
	 * KenedoSystemException is not. It used to return false for all three, which is why an operator
	 * refusing to copy a currency with a unique code was told to notify their service provider.
	 *
	 * @param object $data model data object
	 * @return int ID of the new record
	 * @throws KenedoValidationException if the copy would produce a record that is not acceptable
	 * @throws KenedoSystemException if the copy failed for a reason the caller cannot act on
	 * @throws Exception with code KenedoProperty::ERROR_COPY_NOT_POSSIBLE if the record cannot be copied at all
	 * @see docs/migration-to-cb4/exceptions-and-validation.md
	 */
	public function copy($data) {

		// Start a timer if there is none already (may be set in a recursion-parent or in the controller)
		if (KLog::timerExists('ModelCopyMethod') == false) {
			KLog::start('ModelCopyMethod');
		}

		$db = KenedoPlatform::getDb();

		KLog::log('Starting copying data for model "' . get_class($this) . '". ID '.$data->{$this->getTableKey()}.' - ' . KLog::time('ModelCopyMethod'), 'custom_copying');
		KLog::log('Model '.get_class($this). ' starts its transaction.', 'custom_copying');
		$db->startTransaction();

		try {

			$newData = clone $data;

			$oldId = $data->{$this->getTableKey()};

			if (empty($oldId)) {
				$logMsg = 'Data for model "' . get_class($this) . '" has no primary key value. Data was '.var_export($data, true).'. Aborting';
				KLog::log($logMsg, 'custom_copying');
				throw KenedoSystemException::logged($logMsg);
			}

			// Unset the primary key value prior storing
			$newData->{$this->getTableKey()} = null;

			// Prepare the base data
			$baseData = new stdClass();
			$properties = $this->getProperties();
			foreach ($properties as $property) {
				$keys = $property->getDataKeysForBaseTable($newData);
				foreach ($keys as $key) {

					if (!property_exists($newData, $key)) {
						throw KenedoSystemException::logged('Property '.$this->getModelName().':'.$property->propertyName.' says key "'.$key.'" is for base table, but is not set. Full data object is '.var_export($newData, true));
					}

					// Ask the property rather than taking the value verbatim: a unique column has to
					// become something else on a copy, and only the property knows how.
					$baseData->{$key} = $property->getValueForCopy($key, $newData);
				}
			}

			// Copy the record's base table row..
			$db->insertObject($this->getTableName(), $baseData, $this->getTableKey());
			// and get the primary key ID of the new record
			$newId = $baseData->{$this->getTableKey()};
			$newData->{$this->getTableKey()} = $newId;

			// Hardly possible, but if we somehow didn't get an ID, abort all
			if (empty($newId)) {
				$msg = 'After copying the model\'s base record, we got no new primary key ID. Model class was '.get_class($this).', ID was '.$data->{$this->getTableKey()}.'. Copied data was "'.var_export($baseData, true).'". Aborting.';
				throw KenedoSystemException::logged($msg);
			}

			self::recordCopyId($this->getModelName(), $oldId, $newId);

			// Get the model's properties
			$properties = $this->getProperties();

			// Loop through for copying property-specific data
			foreach ($properties as $property) {

				//KLog::log('Copying property ' . get_class($this) . '\\' . $property->propertyName . '. Property type is ' . get_class($property) . ' - ' . KLog::time('ModelCopyMethod'), 'custom_copying');

				// A property that cannot copy its data throws, and the exception says which kind of
				// problem it is. A `false` return is the old protocol - it carries no such distinction,
				// so it can only be read as "something broke".
				//
				// MIND THE MISSING ROLLBACK: this used to roll back here and return false. Rolling back
				// is the catch block's job now, and doing it here as well would pop two savepoints off
				// KenedoDatabase's stack for one nesting level.
				$success = $property->copy($data, $newId, $oldId);

				if ($success === false) {

					$logMsg = 'Copying property '.get_class($this).'\\'.$property->propertyName.' failed. It returned false and raised no exception, so there is no reason to report beyond whatever it logged itself (see above in the log file).';
					KLog::log($logMsg, 'custom_copying');

					throw KenedoSystemException::logged($logMsg);

				}

			}

			// copy child models
			$childModelName = $this->getChildModel();

			if ($childModelName) {

				// Get the child model and foreign key property name
				$childModel = KenedoModel::getModel($childModelName);
				$fkPropName = $this->getChildModelForeignKey();

				// Make sure the foreign key property name is set in child model
				if (empty($fkPropName)) {
					throw KenedoSystemException::logged('Copying child model data for model '.get_class($this). ' failed due to a model misconfiguration. It has a child model class "'.$childModelName.'", but no child model foreign key. Check method getChildModelForeignKey');
				}

				// Make sure the foreign key property exists child model
				$childProperties = $childModel->getProperties();
				if (!isset($childProperties[$fkPropName])) {
					throw KenedoSystemException::logged('Copying child model data for model '.get_class($this). ' failed due to a model misconfiguration. child model foreign key "'.$fkPropName.'" does not exist. Available property names are "'.implode(',', array_keys($childProperties)).'" Check method getChildModelForeignKey');
				}

				// We are about to search for child records using the child model's getRecords method. We
				// prepare the filter name of the child model's fk property - ASKED OF THE MODEL, because
				// a foreign key whose list offers no filter control answers '' to getFilterName(), and
				// '' as a filter key applies no WHERE at all: the copy would duplicate every record of
				// the child table onto the copy. @see KenedoModel::getCollectionFilterName
				$fkProperty = $childProperties[$fkPropName];
				$filterName = $childModel->getCollectionFilterName($fkPropName);

				KLog::log('Figured out the filter name for child model\'s foreign key prop "'.$fkProperty->propertyName.'". It is "'.$filterName.'" - '.KLog::time('ModelCopyMethod'),'custom_copying');

				KLog::log('Getting child records from '.get_class($childModel).' with parent ID '.$oldId.'" - '.KLog::time('ModelCopyMethod'), 'custom_copying');
				// Now we get the child records
				$childRecords = $childModel->getRecords(array($filterName => $oldId));

				KLog::log('Got '.count($childRecords).' child records. - '.KLog::time('ModelCopyMethod'),'custom_copying');

				foreach ($childRecords as $childRecord) {

					// We clone the child record here because we manipulate the FK prop's value (because objects from getRecords come referenced, so we do not want to mess up the data for the next guy in the same runtime)
					$childRecordCopy = clone $childRecord;

					// Get the old child record FK value
					$oldChildFkId = $childRecordCopy->{$fkPropName};
					$oldChildPrimaryId = $childRecordCopy->{$childModel->getTableKey()};

					// Set the foreign key value to the new ID of the parent record (MIND WE DO NOT SET THE PRIMARY KEY VALUE OF CHILD RECORD HERE)
					$childRecordCopy->{$fkPropName} = $newId;

					KLog::log('Starting to copy child record ID '.$oldChildPrimaryId.' of '.get_class($this).' - (New fk ID: '.$newId.', Old fk ID: '.$oldChildFkId.') - '.KLog::time('ModelCopyMethod'),'custom_copying');

					// Dare to recurse into the child's copy method.
					//
					// THIS IS THE CASE THE WHOLE CONVERSION EXISTS FOR. A child that refuses - a currency
					// whose code must stay unique, a required field the copy cannot fill - used to return
					// false, and every level up flattened the reason into a string and returned false in
					// turn, so the operator was told "a system error occurred during copying, please
					// notify your service provider" about something they could have fixed in seconds.
					//
					// A thrown exception needs no level to co-operate: it arrives at the controller with
					// its type and its reason intact. The child has already rolled back its own savepoint
					// and rethrown, and our catch block rolls back ours, so the unwind stays balanced
					// without anyone checking a return value.
					$childModel->copy($childRecordCopy);

					KLog::log('Copying child model record was successful. - '.KLog::time('ModelCopyMethod'),'custom_copying');

				}

				KLog::log('Model '.get_class($this). ' finished copying all child records - '.KLog::time('ModelCopyMethod'),'custom_copying');

			}

			KLog::log('Model '.get_class($this). ' commits its transaction.', 'custom_copying');

			ConfigboxAssignmentsHelper::forgetForTable($this->getTableName());
			KenedoPropertyTranslatable::forget();

			KenedoObserver::triggerEvent('onAfterCopyRecord', array($this->getModelName(), $newData));

			$db->commitTransaction();

			return $newId;

		}
		// CATCHES Throwable, NOT Exception. A TypeError or an Error is not an Exception, so a
		// `catch (Exception)` here would let one past WITHOUT ROLLING BACK - leaving this level's
		// savepoint on KenedoDatabase's stack and every enclosing rollback popping the wrong one.
		// That is not hypothetical: count(NULL) on PHP 8 is a TypeError, and one of those was
		// reaching a render path in this very codebase.
		catch (Throwable $e) {

			KLog::log('Model '.get_class($this). ' rolls back its transaction.', 'custom_copying');
			$db->rollbackTransaction();

			// EVERY throwable is rethrown from here - rollback, then rethrow, never swallow. That is
			// what lets a reason survive the recursion: each level undoes its own savepoint and passes
			// the reason on with its identity intact, so what the controller catches is what was
			// originally raised, not the Nth flattening of it.
			//
			// What each level DOES add is where it was: a refusal raised while copying a question of a
			// page of a product should say so, or the operator is handed "Field Title cannot be empty"
			// about one of forty records they cannot identify.
			$context = 'copy of '.$this->getModelName().' ID '.(isset($oldId) ? $oldId : '?');

			if ($e instanceof KenedoException) {
				$e->addContext($context);
			}

			KLog::log($e->getMessage(), 'custom_copying');

			// The two refusals below are rethrown AS THEY ARE rather than being logged as errors. A
			// record that cannot be copied, or a field the copy would leave invalid, is the operator's
			// to fix; logging it as an incident buries the incidents that matter.

			// Some records simply cannot be copied - a unique value with no rule for making a copy
			// distinct, say. That is a fact about the record, not a fault.
			if ($e->getCode() === KenedoProperty::ERROR_COPY_NOT_POSSIBLE) {
				throw $e;
			}

			// A validation refusal keeps its identity through the recursion too - copying a child
			// entity can hit the same unique value or missing field as saving one would.
			if ($e instanceof KenedoValidationException) {
				throw $e;
			}

			// Already diagnosed and logged where it was raised - do not log it again per level, that
			// is how one failure becomes five log entries and the identifier stops meaning anything.
			if ($e instanceof KenedoSystemException) {
				throw $e;
			}

			// Anything else is a genuine failure that reached us raw. It becomes a system exception so
			// the layers above have a type to branch on, and its detail goes to the log rather than to
			// a response a shop's customer might read.
			throw KenedoSystemException::fromException($e, $context);

		}

	}

	/**
	 * Records an old ID -> new ID mapping for the copy currently in progress, under BOTH the model's
	 * current name and its legacy `admin`-prefixed one.
	 *
	 * WHY THE DOUBLE ENTRY - this is a bug fix, not belt-and-braces. Copy IDs are keyed by
	 * getModelName(), which is the model class name minus its `ConfigboxModel` prefix. When the admin
	 * prefix was dropped from the model class names (ConfigboxModelAdminQuestions ->
	 * ConfigboxModelQuestions, @see getModel()'s shim for the same rename), that key silently changed
	 * from 'adminquestions' to 'questions' - but every consumer still looks the mapping up under the
	 * OLD name:
	 *
	 *   ConfigboxConditionQuestionProperty::getCopiedConditionData  $copyIds['adminquestions'|'adminanswers']  (since rewritten onto getCopiedId)
	 *   ConfigboxCalcTermQuestionProperty::getCopiedTermData        $copyIds['adminquestions']                 (same)
	 *   ConfigboxModelCalccodes::copyAcrossProducts                 $copyIds['adminquestions']
	 *   ConfigboxModelCalcmatrices::copyAcrossProducts              $copyIds['adminquestions'|'adminanswers']
	 *
	 * So the lookups missed, and copying a product produced one whose rules, calc terms, calc codes
	 * and matrix axes still pointed at the SOURCE product's questions and answers. Measured on the
	 * demo catalogue before this fix: 0 of 7 rule references in the copy were remapped.
	 *
	 * Writing both keys fixes every consumer at once - including customization code, which is full of
	 * the old names by string and cannot be reached from here. Consumers may read either name; new
	 * code should use the current one.
	 *
	 * PUBLIC because copy() is not the only thing that creates copies: the product importer builds the
	 * same mapping as it recreates records from a package, and it must build it the same way or it
	 * reintroduces the very bug described above in new code.
	 *
	 * @param string $modelName Current model name, as returned by getModelName()
	 * @param int    $oldId     ID of the record being copied
	 * @param int    $newId     ID of the copy
	 * @return void
	 * @see ConfigboxProductTransferImportHelper
	 */
	public static function recordCopyId($modelName, $oldId, $newId) {

		self::$copyIds[$modelName][$oldId] = $newId;

		// The rename only ever dropped a leading "admin", so the legacy name is that prefix put back.
		// Guard against double-prefixing a model that legitimately starts with "admin".
		if (strpos($modelName, 'admin') !== 0) {
			self::$copyIds['admin'.$modelName][$oldId] = $newId;
		}

	}

	/**
	 * Resolves a record ID through a copy mapping: given an ID as it was in the source, returns the
	 * ID of its copy.
	 *
	 * Accepts the model name under either spelling (see recordCopyId), so a caller may pass the
	 * current name or the legacy `admin`-prefixed one and get the same answer.
	 *
	 * AN ID THAT IS NOT IN THE MAPPING IS RETURNED UNCHANGED, and that is the meaningful case rather
	 * than a fallback: it means the reference points OUTSIDE what was copied - a calculation shared
	 * with another product, a question in a different product. Such a reference must keep pointing
	 * where it pointed. The call sites used to index the mapping directly, so these produced NULL and
	 * wrote it straight into a foreign key column (`question_id_a`, `column_question_id`, …),
	 * quietly severing the reference instead of leaving it alone.
	 *
	 * @param array      $copyIds   The mapping, as held in self::$copyIds
	 * @param string     $modelName Model name in either spelling, e.g. 'questions' or 'adminquestions'
	 * @param int|string $oldId     ID as it was in the source
	 * @return int|string The copy's ID, or $oldId when the reference was not part of the copy
	 */
	public static function getCopiedId($copyIds, $modelName, $oldId) {

		if (empty($oldId)) {
			return $oldId;
		}

		if (isset($copyIds[$modelName][$oldId])) {
			return $copyIds[$modelName][$oldId];
		}

		// Try the other spelling of the name - callers written before/after the admin-prefix rename
		// pass different ones, and both must resolve.
		$alternate = (strpos($modelName, 'admin') === 0) ? substr($modelName, 5) : 'admin'.$modelName;

		if (isset($copyIds[$alternate][$oldId])) {
			return $copyIds[$alternate][$oldId];
		}

		return $oldId;

	}

	function copyRulesAndCalculations($recordId, $copyIds) {

		// Get the model's properties
		$properties = $this->getProperties();

		foreach ($properties as $property) {
			if (is_a($property, 'KenedoPropertyRule')) {
				$record = $this->getRecord($recordId);
				$property->copyRule($record, $copyIds);
			}
			elseif (is_a($property, 'KenedoPropertyCalculation')) {
				$record = $this->getRecord($recordId);
				$property->copyCalculation($record, $copyIds);
			}
			elseif (is_a($property, 'KenedoPropertyCalculationOverride')) {
				$record = $this->getRecord($recordId);
				$property->copyOverrides($record, $copyIds);
			}
			elseif(is_a($property, 'KenedoPropertyChildentries')) {

				// THE SAME SETTING THE COPY ITSELF READS, and it has to be read here too rather than
				// left to take care of itself. This walk runs over the records a copy has just
				// produced (@see ConfigboxModelProducts::copy passes the NEW id), so for a normal
				// parent/child list a skipped property leaves nothing here to find - but a property
				// with an empty `viewFilters` builds an empty filter array below, which matches
				// EVERY record of the child model rather than none.
				// @see KenedoPropertyChildentries::$copyWithParent
				if (!$property->getPropertyDefinition('copyWithParent', true)) {
					continue;
				}

				$record = $this->getRecord($recordId);
				if ($record) {
					$view = KenedoView::getView($property->getPropertyDefinition('viewClass'));
					$childEntriesModel = $view->getDefaultModel();
					$viewFilters = $property->getPropertyDefinition('viewFilters');

					// Prepare the filter array for loading the child records
					$filters = array();
					foreach ($viewFilters as $viewFilter) {
						$filters[$viewFilter['filterName']] = $record->{$viewFilter['filterValueKey']};
					}

					// This should give you all the child records to copy
					$childEntriesRecords = $childEntriesModel->getRecords($filters);
					foreach ($childEntriesRecords as $childEntriesRecord) {
						$childEntriesModel->copyRulesAndCalculations($childEntriesRecord->{$childEntriesModel->getTableKey()}, $copyIds);
					}
				}

			}
		}

		$childModelName = $this->getChildModel();
		$foreignKeyPropName = $this->getChildModelForeignKey();

		if ($childModelName) {
			$childModel = KenedoModel::getModel($childModelName);

			// @see KenedoModel::getCollectionFilterName - not getFilterName(), which answers '' for a
			// key whose list offers no filter control, and '' collects the whole table.
			$filterName = $childModel->getCollectionFilterName($foreignKeyPropName);

			$childRecords = $childModel->getRecords([$filterName=>$recordId]);
			foreach ($childRecords as $childRecord) {
				$childModel->copyRulesAndCalculations($childRecord->{$childModel->getTableKey()}, $copyIds);
			}

		}

	}


	/**
	 * Puts a column-backed property's intended value on a data object that has none.
	 *
	 * The policy, in one place because two callers need it: the DECLARED default if there is one, else
	 * NULL for a nullable column, else 0 for a numeric one and '' for anything else. The declared default
	 * outranks nullability - a property type may default to nullable while the actual column is NOT NULL
	 * (layoutname's pseudojoin does), and the declared default is the intended value either way.
	 *
	 * @param object          $data
	 * @param KenedoProperty  $property
	 * @return void
	 */
	protected function setDeclaredDefault($data, $property, $key = null) {

		$key = ($key === null) ? $property->propertyName : $key;

		$declaredDefault = $property->getPropertyDefinition('default', null);

		if (is_scalar($declaredDefault)) {
			$data->{$key} = $declaredDefault;
		}
		elseif ($property->getNullable()) {
			$data->{$key} = null;
		}
		else {
			$data->{$key} = preg_match('/int|decimal|float|double/i', (string) $property->getDataType()) ? 0 : '';
		}

	}

	function getDataFromTransferRecord($transferRecord, $propertyFilePaths, $filesBaseDir) {

		$data = new stdClass();

		$properties = $this->getProperties();

		foreach ($properties as $property) {
			$property->getDataFromTransferRecord($data, $transferRecord, $propertyFilePaths, $filesBaseDir);
		}

		// A PACKAGE FROM ANOTHER PLATFORM DOES NOT CARRY EVERY PROPERTY THIS ONE HAS. Property
		// definitions are scoped with 'platforms': baseprice is not a Magento property (Magento prices
		// from its own catalogue) and layoutname is not one either, while both columns exist here and are
		// NOT NULL. The properties simply have no key in the package, and this install's default is the
		// only sensible value for something the source had no concept of.
		//
		// Without this the first Magento-to-Joomla transfer died twice over: "Column 'layoutname' cannot
		// be null", and then - once the property stopped forcing NULL - store()'s own guard, "Property
		// products:baseprice says key baseprice is for base table, but is not set".
		// Driven by getDataKeysForBaseTable(), the SAME source of truth store()'s guard uses - a property
		// can own several base-table keys and they need not be named after it (answers:price_overrides
		// is one), so filling by propertyName alone missed exactly the ones that then blew up.
		foreach ($properties as $property) {

			foreach ($property->getDataKeysForBaseTable($data) as $key) {

				if (property_exists($data, $key)) {
					continue;
				}

				$this->setDeclaredDefault($data, $property, $key);

			}

		}

		return $data;

	}

	function getExportData(int $id) {

		$exportData = new stdClass();

		$record = $this->getRecord($id);

		if (!$record) {
			throw KenedoSystemException::logged('Cannot export '.get_class($this).' ID '.$id.' - no such record.');
		}

		$exportData->modelName = get_class($this);
		$exportData->record = $record;

		// Always present, even on a leaf. It used to be set only when a child model existed, so
		// consumers had to test for the key rather than iterate it.
		$exportData->childRecords = [];

		// Get child records
		$childModelName = $this->getChildModel();

		if ($childModelName) {

			// Get the child model and foreign key property name
			$childModel = KenedoModel::getModel($childModelName);
			$fkPropName = $this->getChildModelForeignKey();
			$childModelKey = $childModel->getTableKey();

			// Make sure the foreign key property name is set in child model
			if (empty($fkPropName)) {
				throw new Exception('Copying child model data for model '.get_class($this). ' failed due to a model misconfiguration. It has a child model class "'.$childModelName.'", but no child model foreign key. Check method getChildModelForeignKey');
			}

			// Make sure the foreign key property exists child model
			$childProperties = $childModel->getProperties();
			if (!isset($childProperties[$fkPropName])) {
				throw new Exception('Copying child model data for model '.get_class($this). ' failed due to a model misconfiguration. child model foreign key "'.$fkPropName.'" does not exist. Available property names are "'.implode(',', array_keys($childProperties)).'" Check method getChildModelForeignKey');
			}

			// We are about to search for child records using the child model's getRecords method. We
			// prepare the filter name of the child model's fk property - @see
			// KenedoModel::getCollectionFilterName, which falls back to the column reference. Reading
			// getFilterName() directly let a list's lack of a filter CONTROL answer '', and a package
			// built with '' as its filter key would carry every record of the child table.
			$filterName = $childModel->getCollectionFilterName($fkPropName);

			// Now we get the child records
			$childRecords = $childModel->getRecords(array($filterName => $id));

			foreach ($childRecords as $childRecord) {
				$exportData->childRecords[] = $childModel->getExportData($childRecord->{$childModelKey});
			}

		}

		$properties = $this->getProperties();

		$exportData->propertyChildEntries = [];
		$exportData->propertyFilePaths = [];

		// Where each property points, so the importer can re-aim it. Whether a given reference is
		// re-aimed or resolved by name depends on what else is in the package, which is decided in
		// ConfigboxProductTransferHelper - here we only report. @see KenedoProperty::getExportReference
		$exportData->references = [];

		// The lists this record has, also the empty ones: an import that makes a product identical to the
		// package has to tell "none" from "this package does not know about them".
		$exportData->childProperties = [];

		foreach ($properties as $property) {

			if ($property->getTransferChildRelation() !== NULL) {
				$exportData->childProperties[] = $property->propertyName;
			}

			$propertyChildEntries = $property->getPropertyChildTransferItems($record);

			if (!empty($propertyChildEntries)) {
				$exportData->propertyChildEntries[$property->propertyName] = $propertyChildEntries;
			}

			$propertyFiles = $property->getPropertyFilePaths($record);
			if (!empty($propertyFiles)) {
				$exportData->propertyFilePaths[$property->propertyName] = $propertyFiles;
			}

			$reference = $property->getExportReference($record);
			if ($reference !== NULL) {
				$exportData->references[$property->propertyName] = $reference;
			}

		}

		return $exportData;

	}

	/**
	 * Does nothing. @see forgetRecord() for why it still exists.
	 *
	 * Added while record memoization was still in place, to give the MCP server's in-process dispatcher
	 * a way to start each tool call with the state a fresh process would have. Record memoization has
	 * since been removed outright — every read is a read — so there is nothing left for it to drop.
	 *
	 * NOTE for anyone reinstating a cache here: this being a no-op is now load-bearing in the opposite
	 * direction. Caches that outlive a logical request produced measurably wrong answers (an external
	 * UPDATE between two identical reads in one process was invisible to the second), which is what
	 * this method existed to prevent.
	 *
	 * @deprecated Since record memoization was removed. Safe to call; safe to delete from your code.
	 * @return void
	 */
	public static function forgetAllRecords() {
	}

	/**
	 * Does nothing. getRecord() and getRecords() no longer memoize, so there is nothing to forget.
	 *
	 * KEPT AS A NO-OP DELIBERATELY: calling it was the documented way to make a model re-read after a
	 * write, so customization code is full of these calls and every one of them is still correct — the
	 * reads it was protecting are simply always fresh now. Removing the method would break that code
	 * for no gain.
	 *
	 * @deprecated Since record memoization was removed. Safe to call; safe to delete from your code.
	 * @param int $id Ignored.
	 * @return void
	 */
	public function forgetRecord($id) {
	}

	/**
	 * Does nothing. @see forgetRecord() for why it still exists.
	 *
	 * @deprecated Since record memoization was removed. Safe to call; safe to delete from your code.
	 * @return void
	 */
	public function forgetRecords() {
	}

	/** @var array<string,string>|null Metadata memo: column name => 'int'|'float'. @see getCastMap() */
	protected $memoCastMap = null;

	/**
	 * Which keys of this model's records carry numeric values, and as what.
	 *
	 * Built from the DECLARED column types, so the definitions stay the one source
	 * (@see KenedoProperty::getReadCast(), KenedoProperty::getSelectCasts()). The columns a join
	 * carries over from its parent models (joinedby_*) are listed too, cast by the PARENT's column
	 * type, so an id arrives as a number on every record that carries it. Only int-ish and
	 * float-ish columns are listed - booleans deliberately stay '1'/'0' strings (the codebase
	 * compares them loosely everywhere, and a real bool breaks every === '1'), and enums, datetimes
	 * and JSON blobs are strings by nature.
	 *
	 * Metadata memo, not a record memo: derived from definitions, cannot go stale within a request.
	 *
	 * @return array<string,string> record key => 'int'|'float'
	 */
	protected function getCastMap() {

		if ($this->memoCastMap === null) {

			$this->memoCastMap = array();

			foreach ($this->getProperties() as $property) {
				// The property's own column, plus for a join the parent columns it carries onto the
				// record (joinedby_*, recursively) - each cast as the parent's own read casts it.
				$this->memoCastMap = array_merge($this->memoCastMap, $property->getSelectCasts());
			}

		}

		return $this->memoCastMap;

	}

	/**
	 * Casts a record's numeric columns to real PHP ints and floats, in place.
	 *
	 * mysqli hands every value over as a string; getRecord() and getRecords() run this so callers
	 * get 5, not '5'. LOOSE types only - the values are cast, nothing is declared strict, and the
	 * rest of the system keeps comparing however it always has. NULL stays NULL (nullable columns),
	 * and anything not in the cast map - strings, '1'/'0' booleans, dates, JSON - is untouched.
	 *
	 * @param object $record
	 * @return void
	 */
	protected function castRecordValues($record) {

		foreach ($this->getCastMap() as $name => $cast) {

			if (!property_exists($record, $name) || $record->{$name} === null) {
				continue;
			}

			$record->{$name} = ($cast === 'int') ? (int) $record->{$name} : (float) $record->{$name};

		}

	}

	/**
	 * In case the model implements CRUD method itself, just return an array.
	 * @return array[]|array Array of the model's property definitions.
	 */
	function getPropertyDefinitions() {
		return array();
	}

	/**
	 * Model name bases (lower-case, without the "ConfigboxModel"/"KenedoModel" prefix) whose
	 * model_property_customization files should ALSO be loaded and merged for this model.
	 *
	 * Used when a model has been renamed or merged and existing per-site customization files
	 * still live under the old file base. The stock implementation covers the one rename every
	 * admin model went through - the loss of the admin prefix - so that a site's adminproducts.php,
	 * admincustomers.php, ... keep adding their fields: a customization file that is no longer
	 * looked for fails without a trace, the fields are simply gone from forms, lists and saves.
	 * Only for the models that really had the prefix (see getFormerAdminModelBases()); any other
	 * model has no legacy name to honour.
	 *
	 * A model that was renamed or merged beyond that overrides this and ADDS its older bases to
	 * parent's. Order is precedence: on a property defined twice the earlier file wins, the model's
	 * own file before all of them. See getCustomPropertyDefinitions().
	 *
	 * @return string[]
	 */
	function getLegacyCustomizationAliases() {

		$ownBase = $this->getCustomizationFileBase();

		if (in_array($ownBase, self::getFormerAdminModelBases())) {
			return array('admin'.$ownBase);
		}

		return array();

	}

	/**
	 * The file base (and function name suffix) this model's own model_property_customization file goes by.
	 * @return string
	 */
	protected function getCustomizationFileBase() {
		return strtolower( substr(get_class($this), strpos(get_class($this), 'Model') + 5 ) );
	}

	/**
	 * Gets custom property definitions from the customization folder to be merged with the regular ones.
	 *
	 * Loads this model's own `model_property_customization/<base>.php` file plus any files named
	 * by getLegacyCustomizationAliases() (for renamed/merged models). Each file is loaded
	 * defensively: a customization function that throws or references something removed by a core
	 * refactor is logged and skipped rather than white-screening the whole admin. Definitions from
	 * legacy alias files are normalised for the current model (e.g. an external-storage foreignTableKey
	 * that still points at a renamed base key) — see normaliseLegacyCustomPropertyDefinitions(). Loading
	 * a legacy alias file logs a line to the deprecated log, so a site can find and rename it.
	 *
	 * @return array[]|array Array of the model's property definitions.
	 */
	function getCustomPropertyDefinitions() {

		$customPropDefs = array();

		$dir = KenedoPlatform::p()->getDirCustomization().'/model_property_customization';

		$ownBase = $this->getCustomizationFileBase();

		// The model's own file first, then any legacy aliases (renamed/merged-from models).
		$bases = array_merge(array($ownBase), $this->getLegacyCustomizationAliases());

		foreach ($bases as $base) {

			$path = $dir.'/'.$base.'.php';
			if (is_file($path) == false) {
				continue;
			}

			include_once($path);

			$function = 'customPropertyDefinitions'.ucfirst($base);
			if (function_exists($function) == false) {
				continue;
			}

			// Load defensively: a stale customization must not take down the admin.
			try {
				$defs = $function();
			}
			catch (Throwable $e) {
				KLog::log('Skipping customization function "'.$function.'" for model "'.get_class($this).'" - it errored (likely references something removed by a core refactor): '.$e->getMessage(), 'error');
				continue;
			}

			if (!is_array($defs)) {
				continue;
			}

			// A legacy file keeps working, but nobody learns that they depend on it unless it says so.
			// Once per file and request - type generation and the uncached property getters come
			// through here repeatedly.
			if ($base !== $ownBase) {
				static $legacyFileLogged = array();
				if (empty($legacyFileLogged[$path])) {
					$legacyFileLogged[$path] = true;
					$logMessage = 'Deprecated model property customization file "model_property_customization/'.$base.'.php" loaded for model "'.get_class($this).'". Move its definitions to "'.$ownBase.'.php", function "customPropertyDefinitions'.ucfirst($ownBase).'" - the legacy file name keeps working for now, but only through an alias.';
					if ($base !== 'admin'.$ownBase) {
						$logMessage .= ' The file was written for a model that has since been renamed or merged: its definitions are adapted on load, and that stops once they live in the model\'s own file - check them against the current model when you move them.';
					}
					KLog::log($logMessage, 'deprecated');
				}
			}

			// Normalise legacy-alias defs for this model. The own file needs no normalisation, and neither
			// does the one that merely kept the admin prefix: it was written against this very model, under
			// the name the model had then, so there is nothing from another model's shape to translate.
			if ($base !== $ownBase && $base !== 'admin'.$ownBase) {
				$defs = $this->normaliseLegacyCustomPropertyDefinitions($defs, $base);
			}

			// Later files/aliases override earlier ones on key collisions, matching the old
			// single-file behaviour where the own file was authoritative (loaded first, so we
			// keep own defs by not letting aliases clobber an already-set key).
			foreach ($defs as $key => $def) {
				if (!isset($customPropDefs[$key])) {
					$customPropDefs[$key] = $def;
				}
			}

		}

		return $customPropDefs;

	}

	/**
	 * Adjusts property definitions coming from a legacy (renamed/merged-from) customization file so
	 * they work against this model. The stock implementation returns them unchanged; models that
	 * absorbed another model override this to fix up references (external-storage keys, etc.).
	 *
	 * @param array[] $defs Property definitions from the legacy customization function.
	 * @param string  $legacyBase The legacy file base they came from (e.g. 'adminoptions').
	 * @return array[]
	 */
	function normaliseLegacyCustomPropertyDefinitions($defs, $legacyBase) {
		return $defs;
	}

	/**
	 * Has the property definitions read again at their next use. For what adds properties while a request runs, such as a
	 * renderer or a property customization that was just put into the customization folder.
	 */
	public function forgetProperties() {
		$this->memoGetProperties = array();
		$this->memoCastMap = null;
	}

	/**
	 * @return KenedoProperty[] Keys are the names of the properties
	 */
	function getProperties() {
		if (empty($this->memoGetProperties)) {
			// Get the regular defs
			$propDefs = $this->getPropertyDefinitions();
			// Get the custom defs
			$customPropDefs = $this->getCustomPropertyDefinitions();
			// Merge them together
			$propDefs = array_merge($propDefs, $customPropDefs);
			// Sort them by positionForm
			uasort($propDefs, array('KenedoModel', 'sortProperties'));
			// Loop through and make property objects
			$this->memoGetProperties = array();
			foreach ($propDefs as $propDef) {

				// NO PLATFORM FILTER HERE, DELIBERATELY. Every property exists on every platform, and
				// 'platforms' governs PRESENTATION rather than existence: the property is hidden in
				// the form (KenedoProperty::isVisible) and cannot be required (isRequired) where it
				// does not apply. One shape everywhere is what keeps the surfaces honest - the
				// entity API's writable set, the generated schemas and `cbx_describe_entity` used to
				// disagree with each other precisely because this line made the runtime shape differ
				// per host.
				//
				// Safe because a property that does not apply is inert, not broken: its column is in
				// the shared DDL (one set of migrations for every host), and the one definition that
				// looked like a cross-host hazard is not one - ConfigboxModelCustomergroups'
				// `joomla_user_group_id` joins ConfigboxModelPlatformGroups, which declares no table,
				// so KenedoPropertyJoin adds no SQL join at all; its `#__usergroups` query lives in
				// getGroups(), which only runs to fill a form dropdown that is hidden off Joomla.
				$this->memoGetProperties[$propDef['name']] = $this->getPropertyObject($propDef['type'], $propDef);
			}
		}

		return $this->memoGetProperties;
	}

	/**
	 * The definitions getProperties() is built from: core's (getPropertyDefinitions()) and the store's own
	 * (model_property_customization, getCustomPropertyDefinitions()), the store's winning where both name the
	 * same property, sorted like the form. Read this wherever code works with definition arrays and a store's
	 * own field belongs in it (CLI, MCP, the back-office map, property types) - getPropertyDefinitions() alone
	 * leaves the store's fields out.
	 *
	 * @return array[] Keyed by property name
	 */
	function getEffectivePropertyDefinitions() {

		$propDefs = array_merge($this->getPropertyDefinitions(), $this->getCustomPropertyDefinitions());
		uasort($propDefs, array('KenedoModel', 'sortProperties'));

		return $propDefs;

	}

	/**
	 * Property objects for EVERY platform.
	 *
	 * IDENTICAL TO getProperties() SINCE THE PLATFORM FILTER WAS REMOVED, and kept as a name rather
	 * than deleted because it says what the CALLER means: type generation wants the union across
	 * hosts, and asking for it explicitly keeps the committed artifacts correct even if a future
	 * change reintroduces a per-host runtime shape. It is not memoised, so it also stays usable
	 * where a caller must not share getProperties()' memo.
	 *
	 * @see getProperties() the runtime set, which now carries every platform's properties too
	 * @return KenedoProperty[] Keyed by property name
	 */
	function getPropertiesForAllPlatforms() {

		$propDefs = array_merge($this->getPropertyDefinitions(), $this->getCustomPropertyDefinitions());
		uasort($propDefs, array('KenedoModel', 'sortProperties'));

		$properties = array();

		foreach ($propDefs as $propDef) {
			$properties[$propDef['name']] = $this->getPropertyObject($propDef['type'], $propDef);
		}

		return $properties;

	}

	/**
	 * Property objects built from the STOCK definitions only, ignoring whatever
	 * model_property_customization files this install happens to have. Used by type generation to
	 * tell stock fields from customization-added ones. No platform filtering - origin is about who
	 * defines a field, not where it runs.
	 *
	 * Not memoised - it is called once per generation run, and memoising it would risk handing
	 * out unmerged properties to application code that asked for the real ones.
	 *
	 * @see getProperties() for the effective (base + customization) properties
	 * @return KenedoProperty[] Keyed by property name
	 */
	function getBaseProperties() {

		$propDefs = $this->getPropertyDefinitions();
		uasort($propDefs, array('KenedoModel', 'sortProperties'));

		$properties = array();

		foreach ($propDefs as $propDef) {
			$properties[$propDef['name']] = $this->getPropertyObject($propDef['type'], $propDef);
		}

		return $properties;

	}

	/**
	 * Sorting callable, used in KenedoModel::getProperties()
	 * @see KenedoModel::getProperties
	 * @param $a
	 * @param $b
	 * @return int
	 */
	function sortProperties($a, $b) {

		// A definition may omit positionForm - customization definitions are hand-written, and a
		// stock one did too (examples' id). Reading the key blind raised an E_WARNING per COMPARISON,
		// which is O(n log n) warnings per getProperties() call: pages of log noise from one missing
		// key. Absent sorts as 0, which puts the field first rather than dropping it.
		$positionA = isset($a['positionForm']) ? $a['positionForm'] : 0;
		$positionB = isset($b['positionForm']) ? $b['positionForm'] : 0;

		if ($positionA < $positionB) {
			return -1;
		}
		elseif ($positionA == $positionB) {
			return 0;
		}
		else {
			return 1;
		}
	}

	/**
	 * @param string $propertyType
	 * @param array $propertyDefinition
	 * @return KenedoProperty (Sub-class of it)
	 * @throws Exception if property type is unknown
	 */
	protected function getPropertyObject($propertyType, $propertyDefinition) {

		if (empty(self::$memoPropertyClassNames[$propertyType])) {

			$regularFolder = KenedoPlatform::p()->getComponentDir('com_configbox').'/external/kenedo/properties';
			$customFolder = KenedoPlatform::p()->getDirCustomization().'/properties';

			// The file name is the lowercased type ('taxBehavior' -> 'taxbehavior.php'), so a property type
			// can be declared in CamelCase and still map to a lowercase file. We also try the exact-cased
			// name as a fallback in case a custom property ships a CamelCase file name.
			$candidates = array(
				$customFolder.'/'.strtolower($propertyType).'.php',
				$regularFolder.'/'.strtolower($propertyType).'.php',
				$customFolder.'/'.$propertyType.'.php',
				$regularFolder.'/'.$propertyType.'.php',
			);

			$classFile = null;
			foreach ($candidates as $candidate) {
				if (file_exists($candidate)) {
					$classFile = $candidate;
					break;
				}
			}

			if ($classFile === null) {
				KLog::log('Class file not found for property type "'.$propertyType.'". Looked in "'.$customFolder.'" and "'.$regularFolder.'". Model was "'.$this->getModelName().'", search prop defs were "'.var_export($propertyDefinition, true).'"', 'error');
				throw new Exception('Property type "'.$propertyType.'" not found.');
			}

			// Preserve the type's casing so a CamelCase type ('taxBehavior') resolves to a CamelCase class
			// (KenedoPropertyTaxBehavior). PHP class names are case-insensitive, so existing all-lowercase
			// types ('string' -> KenedoPropertyString) resolve to the same class as before.
			$className = 'KenedoProperty'.ucfirst($propertyType);

			require_once($classFile);

			self::$memoPropertyClassNames[$propertyType] = $className;

		}

		$className = self::$memoPropertyClassNames[$propertyType];

		return new $className($propertyDefinition, $this);

	}

	/**
	 * @return KenedoProperty[]
	 */
	function getPropertiesForListing() {

		$properties = $this->getProperties();
		$returnProperties = array();
		foreach ($properties as $property) {
			if ($property->isInListing()) {
				$returnProperties[$property->getListingPosition()] = $property;
			}
		}
		ksort($returnProperties);
		return $returnProperties;

	}

	/**
	 * Holds the definition of tasks available for listings of that type. Data is used by KenedoViewHelper::renderTaskItems in Admin templates
	 *
	 * @see KenedoViewHelper::renderTaskItems
	 * @return array
	 */
	function getListingTasks() {
		$tasks = array(
			array('title'=>KText::_('Add'), 	'task'=>'add', 'primary'=>true),
			array('title'=>KText::_('Remove'), 'task'=>'remove'),
			array('title'=>KText::_('Copy'), 	'task'=>'copy'),
		);
		return $tasks;
	}

	/**
	 * How a listing of this model is sorted before anyone clicks a column: [propertyName,
	 * 'ASC'|'DESC'], or null for the stock rule (the ordering property, ascending). A log wants
	 * its newest row first.
	 *
	 * @return array|null
	 */
	function getDefaultListSort() {
		return null;
	}

	/**
	 * Whether a record of this model is the SYSTEM'S OWN RECORD - a log row (a sync run, a webhook
	 * delivery, a change-log line) that people read and never edit. The record screen then shows
	 * values instead of inputs and offers Close instead of Save; a layout property (an action
	 * button, a child list) still renders as itself. Storing such a record stays refused by the
	 * model, this only stops the screen from pretending otherwise.
	 *
	 * @return bool
	 */
	function isRecordReadOnly() {
		return false;
	}

	/**
	 * Holds the definition of tasks available for edit forms of that type. Data is used by KenedoViewHelper::renderTaskItems in Admin templates
	 *
	 * @see KenedoViewHelper::renderTaskItems
	 * @return array
	 */
	function getDetailsTasks() {

		if ($this->isRecordReadOnly()) {
			return array(
				array('title'=>KText::_('Close'), 'task'=>'cancel'),
			);
		}

		$tasks = array(
			array('title'=>KText::_('Save and close'), 	'task'=>'store'),
			array('title'=>KText::_('Save'), 			'task'=>'apply', 'primary' => true),
			array('title'=>KText::_('Cancel'), 			'task'=>'cancel'),
		);
		return $tasks;
	}

	/**
	 * Returns the model's name (e.g. 'ConfigboxModelName' becomes 'name')
	 * @param KenedoModel|NULL $model Model object or use NULL to use $this
	 * @return string
	 */
	function getModelName($model = NULL) {
		if ($model === NULL) {
			$model = $this;
		}
		// One reduction, one place. @see normaliseScopeName
		return self::normaliseScopeName(get_class($model));
	}


	/**
	 * A record seeded from the request, with every field the request did NOT carry set to that
	 * property's declared default.
	 *
	 * ABSENCE IS NULL, AND ZERO IS A VALUE. getDataFromRequest() sets NULL for a field the request
	 * does not carry and the read value otherwise - that is the framework's own convention for
	 * "absent", and KenedoModel::store() relies on it to fill a NOT NULL column. This method used to
	 * test empty() instead, which cannot tell an absent field from a supplied 0, '0' or ''. So a
	 * value that was explicitly sent was silently replaced by the default: creating a record through
	 * the entity API with `published = 0` stored `published = 1`, and the caller was told 200. The
	 * same conflation hit `available = 0` on an answer, where nothing surfaces it - an out-of-stock
	 * answer simply stayed orderable.
	 *
	 * It is one loop now. The old first pass walked $data and applied the same default under the
	 * same condition the second pass re-tested, so it could only ever repeat work the second pass
	 * did anyway.
	 *
	 * Note a translatable property owns per-language keys, not its bare name, and deliberately
	 * unsets that name in getDataFromRequest() - so it is absent here by construction and takes the
	 * treatment below. Nothing reads the bare key: its check() and store() both use the language
	 * keys, and getDataKeysForBaseTable() returns none.
	 *
	 * @return object A record with all properties set to default values or empty
	 */
	function initData() {

		$data = $this->getDataFromRequest();

		$props = $this->getProperties();

		foreach ($props as $property) {
			if (!property_exists($data, $property->propertyName) || $data->{$property->propertyName} === NULL) {

				// If request data has a key named 'prefill_<property_name>', then use it
				if (KRequest::getString('prefill_'.$property->propertyName)) {
					$data->{$property->propertyName} = KRequest::getString('prefill_'.$property->propertyName);
				}
				elseif ($property->getPropertyDefinition('default', NULL) !== NULL)  {
					$data->{$property->propertyName} = $property->getPropertyDefinition('default');
				}
				else {
					$data->{$property->propertyName} = NULL;
				}

				try {
					if ($data->{$property->propertyName} && $property->getType() == 'join') {
						/**
						 * @var KenedoPropertyJoin $property
						 */
						$parentModelClass = $property->getPropertyDefinition('modelClass');
						$parentModel = KenedoModel::getModel($parentModelClass);
						$parentProps = $parentModel->getProperties();
						$parentIdProp = $parentProps[$parentModel->getTableKey()];

						$selects = $property->getSelectsForGetRecord();
						array_shift($selects);
						$joins = $property->getJoinsForGetRecord();
						array_shift($joins);

						$query = "
						SELECT ".implode(",\n", $selects)."
						FROM ".$parentModel->getTableName()." AS ".$parentIdProp->getTableAlias()."
						".implode("\n", $joins)."
						WHERE ".$parentIdProp->getTableAlias().'.'.$parentIdProp->getSelectAlias()." = ".$data->{$property->propertyName}."
						";
						$db = KenedoPlatform::getDb();
						$db->setQuery($query);
						$parentData = $db->loadObject();

						foreach ($parentData as $key=>$value) {
							$data->{$key} = $value;
						}

						unset($parentModel, $parentIdProp);
					}
				}
				catch (Exception $e) {
					KLog::log('Experimental adding of parent data to initialized data failed. With error "'.$e->getMessage().'"', 'warning');
					KLog::log('stack trace was '.$e->getTraceAsString(), 'warning');
				}

			}
		}

		return $data;
	}

	/**
	 * The generated record class getRecord() and getRecords() hydrate into - or 'stdClass' when
	 * the model has none (no entity name, or the generated artifact does not exist).
	 *
	 * The name derives from getEntityName() exactly like the generator derives it
	 * (ConfigboxTypeGenerator::getRecordClassName()): 'sales-order' -> ConfigboxRecordSalesOrder.
	 * The class file loads through KenedoAutoload's ConfigboxRecord* fallback.
	 *
	 * @return string
	 */
	public function getRecordClass() {

		if ($this->recordClassName === null) {

			$this->recordClassName = 'stdClass';

			$entityName = $this->getEntityName();

			if ($entityName !== '') {

				$className = 'ConfigboxRecord'.str_replace(' ', '', ucwords(str_replace('-', ' ', $entityName)));

				if (class_exists($className)) {
					$this->recordClassName = $className;
				}

			}

		}

		return $this->recordClassName;

	}

	/**
	 * Turns one fetched row into an instance of the model's record class - or hands it back
	 * untouched when there is none.
	 *
	 * The generated classes extend stdClass, so dynamic properties stay allowed and every loose
	 * habit consumers have keeps working ($record instanceof stdClass included). Hydration is a
	 * plain property copy - the generated files hold shape, never behaviour.
	 *
	 * @param object $row As fetched by the DB layer
	 * @return object
	 */
	protected function hydrateRecord($row) {

		$className = $this->getRecordClass();

		if ($className === 'stdClass') {
			return $row;
		}

		$record = new $className();

		foreach (get_object_vars($row) as $key => $value) {
			$record->$key = $value;
		}

		return $record;

	}

	/**
	 * @param int $id Record ID
	 * @param string   $languageTag Language for translatable fields (format de-DE), leave empty to use current system language
	 * @return object|null An instance of getRecordClass() (concrete models narrow this via their
	 *                     class-level @method tag), or null when no record has that ID
	 * @throws Exception if a bad language tag was selected
	 */
	function getRecord($id, $languageTag = '') {

		// Default to current system language
		if ($languageTag == '') {
			$languageTag = KText::getLanguageTag();
		}

		// Throw and exception if a bad language was selected
		if (!in_array($languageTag, KenedoLanguageHelper::getActiveLanguageTags())) {
			$logMsg = 'Requested records with language "'.$languageTag.'", but it is not an active language.';
			KLog::log($logMsg, 'error');
			throw new Exception('Requested records with language "'.$languageTag.'", but it is not an active language.', 500);
		}

		$this->languageTag = $languageTag;

		$props = $this->getProperties();
		$selects = array();
		$joins = array();
		foreach ($props as $prop) {
			$selects = array_merge($selects, $prop->getSelectsForGetRecord());
			$joins = array_merge($joins, $prop->getJoinsForGetRecord());
		}

		asort($selects);

		$db = KenedoPlatform::getDb();

		$query = "SELECT
			".implode(", \n", $selects)."

			FROM ".$db->getQuoted($this->getTableName())." AS ".$this->getModelName()."

			".implode("\n\n", $joins);

		$query .= "\n\nWHERE ".$db->getQuoted($this->getModelName()).".".$db->getQuoted($this->getTableKey())." = ".intval($id);

		// A record outside what the current user may see is answered like one that does not exist.
		foreach ($this->getAccessWheres() as $accessWhere) {
			$query .= " AND ".$accessWhere;
		}

		$db->setQuery($query);
		$record = $db->loadObject();

		if (!$record || $record->{$this->getTableKey()} === null) {
			$record = null;
		}

		if ($record) {

			$record = $this->hydrateRecord($record);

			// One query for every translatable field of this record, before the per-property pass asks
			// for them one at a time. @see KenedoPropertyTranslatable::preload()
			KenedoPropertyTranslatable::preload($this, [$id]);

			foreach ($props as $prop) {
				$prop->appendDataForGetRecord($record);
			}

			$this->castRecordValues($record);
		}


		return $record;

	}

	/**
	 * Returns records of the model's type.
	 * @param string[] 	$filters 		See KenedoView::getFiltersFromUpdatedState()
	 * @param string[] 	$pagination 	See KenedoView::getPaginationFromUpdatedState()
	 * @param array[] 	$sortSpecs 		See KenedoView::getOrderingFromUpdatedState()
	 * @param string   	$languageTag 	Language for translatable fields (format de-DE), leave empty to use current system language
	 * @param boolean 	$countOnly 		If you simply want to get the count of records for the given $filters
	 *
	 * @return object[]|int Array of getRecordClass() instances (concrete models narrow this via their
	 *                      class-level @method tag) or the number of records if $countOnly == true
	 * @throws Exception
	 * @see KenedoView::getFiltersFromUpdatedState(), KenedoView::getPaginationFromUpdatedState(), KenedoView::getOrderingFromUpdatedState()
	 *
	 */
	function getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false) {

		// If we got an empty $languageTag parameter, fall back to current system language
		if ($languageTag == '') {
			$languageTag = KText::getLanguageTag();
		}

		// Throw and exception if a bad language was selected
		if (!in_array($languageTag, KenedoLanguageHelper::getActiveLanguageTags())) {
			$logMsg = 'Requested records with language "'.$languageTag.'", but it is not an active language.';
			KLog::log($logMsg, 'error');
			throw new Exception('Requested records with language "'.$languageTag.'", but it is not an active language', 500);
		}


		// Set the language tag
		$this->languageTag = $languageTag;

		$props = $this->getProperties();
		$selects = array();
		$joins = array();
		$wheres = array();
		$groupByCols = array();

		// Prepare selects, joins and group by items
		foreach ($props as $prop) {
			$selects = array_merge($selects, $prop->getSelectsForGetRecord());
			$joins = array_merge($joins, $prop->getJoinsForGetRecord());
			$groupByCols = array_merge($groupByCols, $prop->getGroupingColumnsForGetRecord());
			$wheres = array_merge($wheres, $prop->getWheres($filters));
		}
		unset($prop);

		// What the current user may see at all - ANDed, so no filter can widen it.
		$wheres = array_merge($wheres, $this->getAccessWheres());

		asort($selects);

		$db = KenedoPlatform::getDb();

		// Prepare ORDER BYs
		// Will be a array of strings with col reference and direction (e.g. array('column_1 ASC', 'column_2 DESC)
		$orderBys = array();
		if (!empty($sortSpecs)) {

			// We used to have $ordering as flat array with a single ordering instruction, now it's an array of
			// ordering instructions. Here we 'upgrade' any legacy flat ones.
			if ( isset( $sortSpecs['propertyName'] ) ) {
				$sortSpecs = array(
					$sortSpecs,
				);
			}

			foreach ($sortSpecs as $sortSpec ) {

				if (is_array($sortSpec) == false || empty($sortSpec['propertyName'])) {
					KLog::log('Misconfigured ordering instructions found. Model is '.get_class($this).'. Ordering instructions were '.var_export($sortSpecs, true), 'error');
				}

				$direction = strtoupper( (!empty($sortSpec['direction'])) ? $sortSpec['direction'] : 'ASC' );

				// property name is either a base model's property name or a reference to a joined model's property
				// table alias and column name
				// This is the joined model's reference. We trust the caller that he writes it right
				// Structure is prop_table_alias.prop_table_column_name
				if ( strstr( $sortSpec['propertyName'], '.' ) ) {
					// Put table and column name/aliases in quotes
					$split = explode('.', $sortSpec['propertyName']);
					$columnReference = $db->getQuoted($db->getEscaped($split[0])).'.'.$db->getQuoted($db->getEscaped($split[1]));
				} else {

					if (empty($props[ $sortSpec['propertyName'] ])) {
						continue;
					}

					$prop = $props[ $sortSpec['propertyName'] ];

					// Join props get special treatment, if you use a join, it will sort by the joined model's prop
					// defined in propNameDisplay
					if ( $prop->getType() == 'join' ) {
						$parentModelName = $prop->getPropertyDefinition( 'modelClass' );
						$parentModel     = KenedoModel::getModel( $parentModelName );
						// If we deal with a join on a non-table-based model, leave all that be.
						if ($parentModel->getTableName() == '') {
							continue;
						}
						$parentProps     = $parentModel->getProperties();
						$displayProp     = $parentProps[ $prop->getPropertyDefinition( 'propNameDisplay' ) ];
						$columnReference = $displayProp->getTableAlias() . '.' . $displayProp->getTableColumnName();
					} else {
						$columnReference = $prop->getTableAlias() . '.' . $prop->getTableColumnName();

						// 'sortExpression' (SQL, {column} is the property's column): for a list that shows something else than
						// the column holds, a label or a title. Rows without a value come last, whichever way it sorts.
						$sortExpression = (string) $prop->getPropertyDefinition('sortExpression', '');
						if ($sortExpression !== '') {
							$columnReference = '('.str_replace('{column}', $columnReference, $sortExpression).')';
							$orderBys[] = $columnReference.' IS NULL';
						}
					}
				}

				$orderBys[] = $columnReference . ' ' . $db->getEscaped($direction);

			}
		}


		// If we do $countOnly drop ORDER BY for a bit of performance gain
		if ($countOnly == true) {
			$orderBys = array();
		}

		// Start the query with the SELECTs
		$query = "SELECT \n".implode(", \n", $selects)."\n\n";

		// Do the FROM
		$query .= "FROM ".$db->getQuoted($this->getTableName())." AS ".$db->getQuoted($this->getModelName());

		// Put in the JOINs
		if (count($joins)) {
			$query .= "\n\n".implode("\n\n", $joins);
		}

		// Add any WHEREs
		if (count($wheres)) {
			$query .= "\n\nWHERE ".implode(' AND ', $wheres);
		}

		// Do GROUP BYs
		if (count($groupByCols)) {
			$query .= "\n\n GROUP BY ".implode(', ', array_unique($groupByCols));
		}

		// And now ORDER BYs
		if (count($orderBys)) {
			$query .= "\n\n ORDER BY ".implode(', ', $orderBys);
		}

		// If it's about counting only, skip all else and count up
		if ($countOnly == true) {
			$db->setQuery($query);
			$records = $db->loadObjectList();
			return count($records);
		}

		// As per pagination, do LIMIT
		if (!empty($pagination) && $pagination['limit'] != 0) {
			$query .= "\n\n LIMIT ".intval($pagination['start']).", ".intval($pagination['limit']);
		}

		// Set the query and get the data
		$db->setQuery($query);

		$records = $db->loadObjectList();

		// If things when bad..
		if (!$records) {
			$records = array();
		}

		foreach ($records as $i => $row) {
			$records[$i] = $this->hydrateRecord($row);
		}

		// One query for the translatable fields of the WHOLE result set, before the per-record pass.
		// This is where it pays: without it the loop below is one lookup per record per translatable
		// property per active language. @see KenedoPropertyTranslatable::preload()
		$recordIds = array();
		foreach ($records as $record) {
			if (isset($record->{$this->getTableKey()})) {
				$recordIds[] = $record->{$this->getTableKey()};
			}
		}
		KenedoPropertyTranslatable::preload($this, $recordIds);

		// Let the props to the data appending
		foreach ($records as $record) {
			foreach ($props as $prop) {
				$prop->appendDataForGetRecord($record);
			}
			$this->castRecordValues($record);
		}



		return $records;

	}

	/**
	 * Conditions every read of this model carries (getRecord() and getRecords(), and with them every
	 * list, form, join dropdown, export and API answer): what the current user may see at all.
	 *
	 * Today that is one rule - a back-office user who is a regional sales manager sees their own
	 * sales partners' records only - and it is decided per TABLE in one class, so a model has
	 * nothing to do to be covered. Empty for every other table and every other user.
	 *
	 * @return string[] SQL conditions on the model's table alias (getModelName()), to be ANDed
	 * @see ConfigboxCommerce2ManagerScope::getWheresForTable()
	 */
	protected function getAccessWheres() {

		$tableName = (string) $this->getTableName();

		if ($tableName === '' || !isset(ConfigboxCommerce2ManagerScope::TABLES[$tableName])) {
			return array();
		}

		return ConfigboxCommerce2ManagerScope::getWheresForTable($tableName, $this->getModelName());
	}

	/**
	 * Returns an array with applicable filter names
	 * @return string[]
	 */
	function getFilterNames() {
		$filterNames = array();
		$props = $this->getProperties();
		foreach ($props as $prop) {
			$propFilterName = $prop->getFilterName();
			if (is_array($propFilterName)) {
				$filterNames = array_merge($filterNames, $propFilterName);
			}
			elseif(!empty($propFilterName)) {
				$filterNames[] = $propFilterName;
			}
		}
		return $filterNames;
	}

	/**
	 * The filter key to collect this model's records by one of its properties - what a walk that has
	 * to find "the records whose foreign key points at this parent" passes to getRecords().
	 *
	 * NOT THE SAME QUESTION AS "DOES THIS COLUMN GET A FILTER CONTROL?", though one method used to
	 * answer both. `KenedoProperty::getFilterName()` returns '' unless the property asked for
	 * `addDropdownFilter` or `addSearchBox` - presentation decisions, taken by whoever designed the
	 * list. The filter MECHANISM has never cared: `getWheres()` matches a key through
	 * `filterNameApplies()`, on `<table alias>.<column>` or `<model>.<property>`, whatever the
	 * property declares. So a property that offers no control is perfectly filterable, and a walk
	 * that reads getFilterName() directly makes a screen layout decide whether a record can be found.
	 *
	 * WHAT THAT COST, because '' is not an error anywhere downstream: `getRecords(array('' => $id))`
	 * matches no property, applies NO WHERE, and hands back EVERY RECORD OF THE TABLE. A copy then
	 * duplicates the whole child table onto the copy; an export packs it into the transfer file. The
	 * product delete cascade is the one caller that noticed, because it refused rather than guessed -
	 * and refusing made every product in the store undeletable, with a 500 behind a Remove button.
	 *
	 * Derived only as a FALLBACK: a property that declares a filter name still wins, so a
	 * customization that redefined what its filter means is honoured exactly as before.
	 *
	 * @param string $propertyName
	 * @return string
	 * @throws KenedoSystemException if this model has no such property - a filter key that matches
	 *         nothing would quietly collect the entire table, which is the one outcome no caller wants
	 * @see KenedoProperty::getFilterName the presentation question
	 * @see KenedoProperty::getWheres, KenedoProperty::filterNameApplies what a key really has to be
	 */
	public function getCollectionFilterName($propertyName) {

		$properties = $this->getProperties();

		if (empty($properties[$propertyName])) {
			throw KenedoSystemException::logged('Model '.$this->getModelName().' has no property "'.$propertyName.'" to collect its records by. Available property names are "'.implode(',', array_keys($properties)).'".');
		}

		$filterName = $properties[$propertyName]->getFilterName();

		if (is_array($filterName)) {
			$filterName = $filterName ? reset($filterName) : '';
		}

		if ((string) $filterName !== '') {
			return $filterName;
		}

		// Safe here, and only here: getTableReferenceForProperty() answers with the property name
		// itself for a property it cannot find, which as a filter key matches nothing - the check
		// above is what keeps that path out of reach.
		return $this->getTableReferenceForProperty($propertyName);

	}

	/**
	 * Returns the table alias and column name for the given property in this model.
	 * E.g. property 'published' in model ConfigboxModelProducts gives you 'products.published'
	 * Or property 'title' (translatable) gives you 'translation_adminproducts_title.text'
	 * @param string $propertyName
	 * @return string
	 * @throws Exception if the propertyName wasn't found in the model
	 */
	function getTableReferenceForProperty($propertyName) {
		$props = $this->getProperties();
		foreach ($props as $propName => $prop) {
			if ($propName == $propertyName) {
				return $prop->getTableAlias().'.'.$prop->getTableColumnName();
			}
		}

		return $propertyName;

//		$msg = 'Property "'.$propertyName.'" not found in model "'.$this->getModelName().'"';
//		KLog::log($msg, 'error');
//		throw new Exception('Encountered an error during loading model data. Please check CB error log file');
	}

	/**
	 * Makes the property 'published' (called Active in the GUI nowadays) 1 or 0
	 * Looks for a GET/POST parameter 'ids', it is supposed to be a comma separated list of record ids
	 *
	 * @param int[] $ids Ids of records to active/deactivate
	 * @param boolean $publish True for publish, False for unpublish
	 * @return true
	 * @throws KenedoSystemException if the model has no published property, or the write failed
	 */
	function publish($ids, $publish = true) {

		$ids = array_map('intval', $ids);

		// Done
		if (count($ids) == 0) {
			return true;
		}

		$db = KenedoPlatform::getDb();

		$properties = $this->getProperties();
		$columnName = '';
		foreach ($properties as $property) {
			if ($property->getType() == 'published') {
				$columnName = $property->propertyName;
			}
		}

		if (empty($columnName)) {
			throw KenedoSystemException::logged('Cannot find property of type "published" in model "'.$this->getModelName().'"');
		}

		$query = "UPDATE `".$this->getTableName()."` SET `".$columnName."` = '".intval($publish)."' WHERE `".$this->getTableKey()."` IN (".implode(',', $ids).")";
		$db->setQuery($query);
		$success = $db->query();

		if ($success !== true) {
			throw KenedoSystemException::logged('Publishing records of model "'.$this->getModelName().'" failed. Database error was: '.$db->getErrorMsg());
		}

		// publish() writes with raw SQL and never reaches store(), so it has to invalidate for itself.
		// It matters more here than almost anywhere: "belongs to" in the assignment relations means
		// "belongs to AND the whole chain is published", so publishing is exactly the operation that
		// changes the answer without changing a single foreign key.
		ConfigboxAssignmentsHelper::forgetForTable($this->getTableName());
			KenedoPropertyTranslatable::forget();

		// The same reason: an observer keeping something in step with the records (the site search
		// index) would never hear of a publish toggle through onAfterStoreRecord.
		KenedoObserver::triggerEvent('onAfterPublishRecord', array($this->getModelName(), $ids, (bool) $publish));

		return $success === true;

	}

	/**
	 * @param int|int[] $ids ID or array of IDs
	 * @return bool
	 */
	function delete($ids) {

		// Trying to track down an elusive case where NULL gets passed - logging a backtrace and normalizing $ids to empty array
		if ($ids === NULL) {

			ob_start();
			debug_print_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
			$trace = ob_get_contents();
			ob_end_clean();

			KLog::log('NULL passed as parameter $ids to KenedoModel::delete(). Model name was "'.$this->getModelName().'". Backtrace was "'.$trace.'"', 'warning');
			$ids = array();

		}

		// The same for deleting (see store()).
		ConfigboxCommerce2ManagerScope::assertMayDelete($this, $ids);

		if (is_numeric($ids)) {
			$ids = array($ids);
		}

		// First check whether every record may go. canDelete() throws when one may not, and the loop
		// keeps going after the first refusal so the operator learns about all of them at once rather
		// than deleting what they can, discovering the next objection, and repeating.
		$refusal = null;

		foreach ($ids as $id) {
			try {
				$this->canDelete($id);
			}
			catch (KenedoValidationException $e) {
				if ($refusal === null) {
					$refusal = $e;
				}
				else {
					$refusal->absorb($e);
				}
			}
		}

		if ($refusal !== null) {
			throw $refusal;
		}

		// Same principle as the file paths below: once the rows are gone, an observer can no longer
		// learn what they belonged to (which product a deleted question was on), so it is told now.
		// Fired after canDelete() let every id through, so a refused delete announces nothing.
		KenedoObserver::triggerEvent('onBeforeDeleteRecord', array($this->getModelName(), array_map('intval', $ids)));

		$db = KenedoPlatform::getDb();

		// ASKED FIRST, BECAUSE AFTERWARDS THERE IS NOBODY LEFT TO ASK. A property finds its files by
		// reading the record - the filename is a column, or a row in another table - so once the
		// delete has run there is no way to learn what they were. This is the only moment the
		// question can be answered.
		//
		// It is the same call, in the same mode, that the preview uses. One code path computes the
		// paths and one does the deleting, so what an operator was shown and what actually goes
		// cannot drift apart.
		$filePaths = $this->getDeletionFilePaths($ids);

		try {

			$db->startTransaction();

			foreach ($ids as $id) {

				// Go trough properties and run their delete method. A property does its DATABASE work
				// here and nothing else - its files were collected above and are removed by the
				// commit. @see KenedoProperty::delete
				$properties = $this->getProperties();
				foreach ($properties as $property) {
					$property->delete($id, $this->getTableName());
				}

				$query = 'DELETE FROM `'.$this->getTableName().'` WHERE `'.$this->getTableKey().'` = '.intval($id);
				$db->setQuery($query);
				$success = $db->query();

				if ($success == false) {
					throw KenedoSystemException::logged('Deleting record ID '.$id.' of model "'.$this->getModelName().'" failed. Database error was: '.$db->getErrorMsg());
				}
				else {
					$this->afterDelete($id);
					ConfigboxAssignmentsHelper::forgetForTable($this->getTableName());
					KenedoPropertyTranslatable::forget();
					KenedoObserver::triggerEvent('onAfterDeleteRecord', array($this->getModelName(), $id));
				}

			}

			// THE LAST THING BEFORE THE COMMIT, and queued rather than done. Registered here, inside
			// the transaction, so that a rollback - this level's or any level above it - discards it
			// along with the rows it belongs to. `KenedoDatabase` is what knows whether this delete
			// is the top of the operation or one level down a cascade, and only the outermost commit
			// lets the queue run. @see KenedoDatabase::deferUntilCommit
			$this->deferFileDeletion($filePaths);

			$db->commitTransaction();

		}
		catch (KenedoException $exception) {

			// Already typed and, where it matters, already logged. Roll back and let it travel.
			$db = KenedoPlatform::getDb();
			$db->rollbackTransaction();
			throw $exception;

		}
		catch (Throwable $exception) {

			$db = KenedoPlatform::getDb();
			$db->rollbackTransaction();

			// A foreign key still pointing at this record is the operator's to resolve - they can go
			// and remove whatever refers to it - so it is a refusal, not an incident, and it is not
			// logged as an error. MySQL says so with errno 1451.
			if ($exception->getCode() == '1451') {
				throw new KenedoValidationException(KText::_('Cannot delete this record because it is linked with other records.'));
			}

			throw KenedoSystemException::fromException($exception, 'Deleting records of model "'.$this->getModelName().'"');

		}

		return true;

	}

	/**
	 * Queues the removal of files a delete has finished with, to happen once the OUTERMOST
	 * transaction commits.
	 *
	 * Outermost rather than this delete's own commit, and that distinction is the entire point when
	 * a delete is nested: `ConfigboxProductDeleteHelper` wraps a whole product cascade in one
	 * transaction, so each `delete()` inside it commits a savepoint while the enclosing level can
	 * still roll everything back. Removing the files at the inner commit would be the same bug in a
	 * smaller window. `KenedoDatabase` tracks the nesting, so it is the one that knows.
	 *
	 * @param string[] $paths
	 * @return void
	 * @see KenedoDatabase::deferUntilCommit
	 */
	protected function deferFileDeletion(array $paths) {

		// The common case by far - most models own no files at all, and queueing a no-op would put an
		// entry on every delete's stack for nothing.
		if (!$paths) {
			return;
		}

		$modelName = $this->getModelName();

		KenedoPlatform::getDb()->deferUntilCommit(function() use ($paths, $modelName) {

			foreach ($paths as $path) {

				if (!is_file($path)) {
					continue;
				}

				if (!unlink($path)) {
					// Logged, not thrown: the records are gone and committed by now, so there is
					// nothing to reconsider - only a leftover file for someone to notice.
					KLog::log('Could not delete the file '.$path.' belonging to a deleted record of model "'.$modelName.'". The record is gone; the file is still there.', 'error');
				}

			}

		});

	}

	/**
	 * The files deleting these records would remove, without removing anything.
	 *
	 * Asks every property to name the files it owns. `KenedoModel::delete()` calls this before it
	 * starts - afterwards the records are gone and nobody can answer - and a confirmation dialog
	 * calls it to tell an operator what a delete will take with it. Same code either way, so what
	 * was shown and what goes cannot drift apart.
	 *
	 * @param int|int[] $ids
	 * @return string[] Absolute paths, de-duplicated
	 * @see KenedoProperty::getDeletionFilePaths
	 */
	public function getDeletionFilePaths($ids) {

		if (is_numeric($ids)) {
			$ids = array($ids);
		}

		// The properties that can own a file at all, asked once for the model rather than once per
		// record. Most models have none, and this method now runs on EVERY delete in the system - a
		// 500-answer delete was walking 62 properties x 500 ids to build an empty array.
		$fileProperties = array();

		foreach ($this->getProperties() as $property) {
			if (self::propertyOwnsFiles($property)) {
				$fileProperties[] = $property;
			}
		}

		if (!$fileProperties) {
			return array();
		}

		$paths = array();

		foreach ($fileProperties as $property) {
			foreach ($ids as $id) {
				foreach ($property->getDeletionFilePaths($id) as $path) {
					$paths[] = $path;
				}
			}
		}

		return array_values(array_unique($paths));

	}

	/**
	 * Whether a property type can own files at all - i.e. whether it overrides
	 * getDeletionFilePaths() rather than inheriting the base's empty answer.
	 *
	 * Memoised per class: the answer cannot change within a request, and the alternative is asking
	 * every property about every record only to be told "none" by nearly all of them.
	 *
	 * @param KenedoProperty $property
	 * @return bool
	 * @see KenedoProperty::getDeletionFilePaths
	 */
	protected static function propertyOwnsFiles($property) {

		$className = get_class($property);

		if (!isset(self::$memoFileOwningProperties[$className])) {
			$method = new ReflectionMethod($className, 'getDeletionFilePaths');
			self::$memoFileOwningProperties[$className] = ($method->getDeclaringClass()->getName() !== 'KenedoProperty');
		}

		return self::$memoFileOwningProperties[$className];

	}

	/**
	 * Soft-abstract method to use for some post-delete processing
	 * @param int $id ID of the record that was deleted
	 */
	function afterDelete($id) {

	}

	/**
	 * Tells whether a record may be deleted, THROWING with the reason when it may not.
	 *
	 * A record still referenced elsewhere is a refusal the operator can act on - they can go and
	 * detach whatever points at it - so it is a KenedoValidationException, and it names the records
	 * in the way. It is not logged as an error: being asked to delete something still in use is a
	 * normal day in an admin UI, not an incident.
	 *
	 * @param int $id
	 * @return true
	 * @throws KenedoValidationException if the record may not be deleted
	 */
	function canDelete($id) {

		$properties = $this->getProperties();
		foreach ($properties as $property) {

			$can = $property->canDelete($id);

			if ($can === false) {
				throw KenedoValidationException::forProperty($property, KText::sprintf('Cannot delete this record because of the data in %s.', $property->getPropertyDefinition('label', $property->propertyName)));
			}

		}

		$usage = $this->getRecordUsage($id);

		if (count($usage) != 0) {
			$feedbackItems = array();
			foreach ($usage as $propertyLabel=>$records) {
				foreach ($records as $record) {
					$feedbackItems[] = $propertyLabel . ' in '.$record->title .' (ID '.$record->id.')';
				}
			}

			throw new KenedoValidationException(KText::sprintf('Cannot delete this record because it is linked with these records. %s', implode(', ', $feedbackItems)));
		}

		return true;
	}

	/**
	 * @param int[] $ordering Key/value pairs (key is record id, value is position)
	 * @return bool
	 */
	function storeOrdering($ordering) {

		if (count($ordering) == 0) {
			return true;
		}

		$db = KenedoPlatform::getDb();

		foreach ($ordering as $id=>$position) {
			$query = "UPDATE `".$this->getTableName()."` SET `ordering` = ".intval($position)." WHERE `".$this->getTableKey()."` = ".intval($id);
			$db->setQuery($query);
			$db->query();
		}

		// Raw SQL again, and ordering is not cosmetic here: the assignment relations hand back pages in
		// configurator order and answers in display order, so a reorder changes what a caller gets back
		// even though every id stays in the same set.
		ConfigboxAssignmentsHelper::forgetForTable($this->getTableName());
			KenedoPropertyTranslatable::forget();

		return true;
	}

	/**
	 * Returns an array with all info regarding where the record is being used (determined by KenedoEntity join fields)
	 * Used for displaying item usage in most edit forms.
	 *
	 * @param int $recordId ID of record to check
	 * @see KenedoEntity::getItemUsage
	 * @return array
	 */
	function getRecordUsage($recordId) {

		$return = array();

		$usageInfo = $this->getRecordUsageInfo();

		if (empty($recordId) || count($usageInfo) == 0) {
			return $return;
		}

		$db = KenedoPlatform::getDb();
		foreach ($usageInfo as $component=>$items) {

			foreach ($items as $modelName=>$propertyInfos) {
				foreach ($propertyInfos as $propertyInfo) {
					$model = KenedoModel::getModel($modelName);
					$propertyDefinitions = $model->getEffectivePropertyDefinitions();

					$titleField = $propertyDefinitions[$propertyInfo['titleField']];
					// A usage whose own record has no title of its own (an answer is named by its
					// question and itself, a calculation matrix by its calculation) brings its title
					// expression and the joins it needs - else the list showed bare ids.
					if (!empty($propertyInfo['titleSelect'])) {
						$select = 'a.id, '.$propertyInfo['titleSelect'].' AS title';
						$join = $propertyInfo['titleJoin'] ?? '';
					}
					elseif ($titleField['type'] == 'translatable') {
						$select = 'a.id, str_title.text AS title';
						$join = "LEFT JOIN `#__configbox_strings` AS str_title ON str_title.key = a.id AND str_title.type = ".(int)$titleField['langType']." AND str_title.language_tag = '".$db->getEscaped(KText::getLanguageTag())."'";
					}
					else {
						$select = 'a.id, a.'.$propertyInfo['titleField'].' AS title';
						$join = '';
					}

					$query = "
					SELECT ".$select."
					FROM `".$model->getTableName()."` AS a
					".$join."
					WHERE `".$propertyInfo['fkField']."` = ".(int)$recordId;

					if (!empty($propertyInfo['filterField'])) {
						$query .= " AND `".$propertyInfo['filterField']."` = '".$db->getEscaped($propertyInfo['filterValue'])."'";
					}

					$db->setQuery($query);
					$usages = $db->loadObjectList();

					// A usage that is itself on its way out in the same cascading delete is not a
					// usage that can stop anything - it will be gone before this record is. Outside a
					// cascade nothing is in scope, so this filters nothing. @see isBeingDeleted
					$usages = array_values(array_filter($usages, function($usage) use ($modelName) {
						return !KenedoModel::isBeingDeleted($modelName, $usage->id);
					}));

					if ($usages) {
						foreach ($usages as $usage) {
							if (trim((string) $usage->title) === '') {
								$usage->title = 'ID '.$usage->id;
							}
							$usage->link = KLink::getRoute('index.php?option='.$component.'&controller='.$propertyInfo['controller'].'&id='.$usage->id.'&task=edit', false);
						}

						$return[$propertyInfo['name']] = $usages;
					}
				}
			}

		}

		return $return;

	}

}
