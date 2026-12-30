<?php

use Rovexo\CbxCore\Catalog\Transfer\PackageClassNames;
use Rovexo\CbxCore\Cbx;

defined('CB_VALID_ENTRY') or die();

/**
 * Putting a product package back - the import half.
 * =================================================
 *
 * TWO MODES, ONE CODE PATH
 *
 *   'new'   - the product is created afresh and every record gets a new ID. For bringing a product
 *             into an install that already has its own catalogue.
 *   'exact' - records keep the IDs they had on the source, overwriting whatever holds those IDs on
 *             the target, and target records the package does not contain are removed. For pushing
 *             a product from staging to live, where the two are meant to end up identical.
 *
 * They differ in exactly one thing: what ID a record gets. Everything after that - re-aiming
 * references, rewriting rules, installing files - is the same work, because both modes end up
 * needing the same question: "the source called this record 42; what is it called here?" In 'new'
 * mode the answer is a fresh ID, in 'exact' mode the answer is 42. So both build the same
 * old-ID -> new-ID mapping and the second pass cannot tell them apart.
 *
 * The mode is chosen HERE, at import time, not at export time - one package can go either way.
 *
 * WHY TWO PASSES
 *
 * A rule on page 1 can name an answer on page 5. Nothing can be re-aimed until everything exists,
 * so the import creates every record first, collecting the ID mapping, and only then rewrites the
 * rules, formulas, matrix axes and overrides. This is the same shape as
 * KenedoModel::copyRulesAndCalculations(), for the same reason.
 *
 * WHY THE REWRITING IS NOT ConfigboxRulesHelper::getRuleCopy()
 *
 * That is the COPY path, and copy semantics are wrong here. When a copy meets a reference to a
 * calculation it makes a NEW COPY of that calculation; an import must instead point at the
 * calculation it already created from the package. Same for formulas. So the rewriting below walks
 * the JSON itself. That also makes it robust against customization-added condition and term types,
 * which a class-dispatching walk would send down the copy path.
 *
 * ONE PRODUCT PER REQUEST
 *
 * Importing a product measures at about a quarter of a second on the demo catalogue, so a product
 * is imported inside one request and one transaction: it either lands completely or not at all.
 * Progress steps are reporting granularity WITHIN that request, and the poller advances one product
 * per request - the same shape as the charset fixer, and for the same reason (a bounded request
 * never meets the CDN timeout).
 *
 * @see ConfigboxProductTransferHelper for the package format and the export half
 * @see ConfigboxProductTransferValidationHelper for what is checked before any of this runs
 */
class ConfigboxProductTransferImportHelper {

	/** Records are created afresh with new IDs. */
	const MODE_NEW = 'new';

	/** Records keep their source IDs, overwriting the target's. */
	const MODE_EXACT = 'exact';

	/**
	 * Models a package may name that this site does not have, without stopping the import: what needs one of
	 * them is LEFT OUT instead - a record that cannot exist without it (a sales partner rate row for a customer
	 * group), an entry of an override column (a price for that group). Customer groups are named by their title,
	 * and a shop the product goes to has groups of its own; the product itself never depends on one.
	 * Validation says so as a warning ("Customer group X not found ... skipped").
	 *
	 * @see isSkippableReference()
	 */
	const SKIPPABLE_REFERENCE_MODELS = array(\Rovexo\CbxCore\Customer\Models\CustomerGroupsModel::class);

	/**
	 * Whether a reference to a record of this model that the site does not have only drops what needs it.
	 *
	 * @param string $modelClass As a package names it (compared case-insensitively)
	 * @return bool
	 */
	public static function isSkippableReference($modelClass) {

		// Either form of a name means the model: a store's list may still say ConfigboxModelCustomerGroups
		foreach (static::SKIPPABLE_REFERENCE_MODELS as $skippable) {
			if (\Rovexo\CbxCore\Framework\Compat\NewNames::same((string) $modelClass, $skippable)) {
				return true;
			}
		}

		return false;

	}

	/** @var array The options of the import that is running. @see importProduct */
	protected static $options = array('targetIds' => array(), 'uniqueSegments' => false);

	/**
	 * Imports one product from a package.
	 *
	 * Runs in a single transaction: a failure anywhere leaves the install exactly as it was.
	 *
	 * @param array  $package      As returned by ConfigboxProductTransferHelper::readProductPackage
	 * @param string $filesBaseDir Directory the package's files were extracted to
	 * @param string $mode         self::MODE_NEW or self::MODE_EXACT
	 * @param array  $resolvedReferences External references already resolved against this install,
	 *                             as [model][sourceId] => targetId. @see ConfigboxProductTransferValidationHelper
	 * @param array  $reassignIds  [model => ids] that get a new ID in exact mode
	 * @param array  $options      `targetIds` ([model => [sourceId => targetId]], exact mode: write each record over the
	 *                             one with that ID; a record without an entry gets a new ID), `isHidden` (store the
	 *                             product unpublished, whatever the package says), `uniqueSegments` (exact mode: give
	 *                             URL segments in use elsewhere another one), `removeCalculationIds` (exact mode:
	 *                             delete these too, except those something still uses), `keepTaxClass` (true: no
	 *                             fallback to the default tax class - a builder's working copy is the same product)
	 * @return array{productId:int, created:array, pruned:array, taxClass:array} taxClass: state (kept, default, none,
	 *                             n/a) and note (what the import result says about it, '' for kept and n/a) -
	 *                             see applyDefaultTaxClass()
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function importProduct(array $package, $filesBaseDir, $mode, array $resolvedReferences = array(), array $reassignIds = array(), array $options = array()) {

		if (!in_array($mode, array(self::MODE_NEW, self::MODE_EXACT), true)) {
			throw KenedoSystemException::logged('Unknown product import mode "'.$mode.'".');
		}

		if (!empty($options['isHidden'])) {
			$package['tree']['record']['published'] = '0';
		}

		// One form of every class name, whoever wrote it: a package of an older format, a map that was kept in
		// the database (an import job, a working copy of the builder), a caller that still says ConfigboxModelX
		$package = Cbx::get(PackageClassNames::class)->inNewNames($package);
		$resolvedReferences = \Rovexo\CbxCore\Framework\Compat\NewNames::inKeys($resolvedReferences);
		$reassignIds = \Rovexo\CbxCore\Framework\Compat\NewNames::inKeys($reassignIds);

		$optionsBefore = self::$options;
		self::$options = $options + array('targetIds' => array(), 'uniqueSegments' => false);
		self::$options['targetIds'] = \Rovexo\CbxCore\Framework\Compat\NewNames::inKeys((array) self::$options['targetIds']);

		// The materials references are checked once, when everything is there
		ConfigboxBomHelper::pauseReferences(true);

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			// The mapping every reference is re-aimed through. Seeded fresh per product: two products
			// in one package are independent imports that happen to share a request.
			KenedoModel::$copyIds = array();

			ConfigboxProductTransferHelper::trace('Product import: starting product '.($package['productId'] ?? '?')
				.' in '.$mode.' mode - '.count($package['calculations'] ?? array()).' calculation(s), '
				.count($resolvedReferences).' resolved outward reference model(s), '
				.count($reassignIds).' model(s) with reassigned ids.');

			$pruned = array();
			$created = array();

			// PASS ONE - bring every record into existence and note what its ID became. The root of a
			// product package is the products model as THIS install resolves it; below the root, every
			// node is admitted by the relation this install's models declare for its position.
			$productId = self::importNode($package['tree'], $mode, $filesBaseDir, $resolvedReferences, NULL, $created, $reassignIds,
				array('model' => \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore(KenedoModel::getModel('ConfigboxModelProducts')), 'foreignKey' => NULL));

			ConfigboxProductTransferHelper::trace('Product import: pass one done - '.self::describeCreated($created).'.');

			// Calculations are not part of the record tree; they are created here so that pass two can
			// re-aim the calculation references that questions, answers and formulas hold.
			self::importCalculations($package, $mode, $created, $reassignIds);

			// PASS TWO - now that everything exists, re-aim what points at it.
			self::remapReferences($package, $created, $resolvedReferences);

			// REMOVING COMES LAST. Until pass two is through, what stays can still point at what goes: a price
			// table at the question that was its axis, a question at the page it was on. Those foreign keys
			// refuse the deletion, so removing first failed on exactly the packages that changed such things.
			if ($mode === self::MODE_EXACT) {
				self::deleteUnusedCalculations(self::$options['removeCalculationIds'] ?? array());
				$pruned = self::pruneRecordsNotInPackage($package, $productId, $created);

				ConfigboxProductTransferHelper::trace('Product import: pruned '
					.count($pruned['pages'] ?? array()).' page(s), '.count($pruned['questions'] ?? array())
					.' question(s), '.count($pruned['answers'] ?? array()).' answer(s) and '
					.count($pruned['others'] ?? array()).' other record(s) this package does not contain.');
			}

			ConfigboxProductTransferHelper::trace('Product import: pass two done - references re-aimed. Committing.');

			// A product without a tax class is taxed at 0 % - while the back office and the buyer box speak of VAT
			$taxClass = empty(self::$options['keepTaxClass']) ? self::applyDefaultTaxClass((int) $productId) : array('state' => 'kept', 'note' => '');

			$db->commitTransaction();

			// Calculations and matrices are cached per product, so an import that did not purge would
			// be invisible to the configurator until something else happened to bump the generation.
			ConfigboxCacheHelper::purgeCache();

			ConfigboxBomHelper::pauseReferences(false);
			ConfigboxBomHelper::runReferencesAfterChange($productId);

			ConfigboxProductTransferHelper::trace('Product import: product '.($package['productId'] ?? '?')
				.' committed as product '.$productId.' - '.self::describeCreated($created).'. Cache purged.');

			return array(
				'productId' => $productId,
				'created'   => $created,
				'pruned'    => $pruned,
				'taxClass'  => $taxClass,
			);

		}
		catch (Throwable $e) {

			$db->rollbackTransaction();

			// PURGED ON THE WAY OUT AS WELL AS ON THE WAY THROUGH. Pass two reads records back while
			// the transaction is still open - the rule remap asks a question what its fields declare -
			// and a cache built from those reads describes rows this rollback has just removed. On the
			// success path the purge below the commit covers it; without one here, a failed import
			// would leave the (APCu-backed, request-crossing) cache holding a product that does not
			// exist.
			ConfigboxCacheHelper::purgeCache();

			// LOGGED HERE AS WELL AS WHEREVER IT CAME FROM, because this is the level that knows the
			// import was rolled back. Without the line, a log holding a failed query says nothing about
			// whether anything survived it - and "did it half-import?" is the first thing anyone asks.
			ConfigboxProductTransferHelper::logProblem('Product import: product '.($package['productId'] ?? '?')
				.' in '.$mode.' mode FAILED and was rolled back - nothing from this product was kept. Reason: '
				.($e instanceof KenedoException ? $e->getContextualMessage() : $e->getMessage()));

			$context = 'import of product '.($package['productId'] ?? '?').' in '.$mode.' mode';

			if ($e instanceof KenedoException) {
				throw $e->addContext($context);
			}

			throw KenedoSystemException::fromException($e, $context);

		}
		finally {
			self::$options = $optionsBefore;
			ConfigboxBomHelper::pauseReferences(false);
		}

	}

	/**
	 * An imported product that has no tax class (the package had none, or named one this site lacks, and the reference
	 * was cleared) gets the store's default tax class - the first of Tax classes, as the setup assistant's prices step
	 * treats it. Without one it would be taxed at 0 % while the order and the buyer box say VAT is charged. Where the
	 * site has no tax class at all the product stays without one, and the note says so.
	 *
	 * Not where products have no tax class of their own (Magento: the host's tax rules apply). Observer
	 * onConfigboxImportDefaultTaxClass(&$taxClassId, $productId) may choose another class (0: leave it without).
	 *
	 * @param int $productId
	 * @return array state (kept, default, none, n/a), note (for the import's result, '' for kept and n/a), taxClassId
	 */
	protected static function applyDefaultTaxClass($productId) {

		$productModel = KenedoModel::getModel('ConfigboxModelProducts');
		$properties = $productModel->getProperties();

		if (!isset($properties['taxclass_id']) || !ConfigboxUpdateHelper::tableFieldExists('#__cbx_products', 'taxclass_id')) {
			return array('state' => 'n/a', 'note' => '', 'taxClassId' => 0);
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT p.`taxclass_id` FROM `#__cbx_products` AS p
			JOIN `#__cbx_tax_classes` AS t ON t.`id` = p.`taxclass_id` WHERE p.`id` = :id", array('id' => (int) $productId));
		$current = (int) $db->loadResult();

		if ($current > 0) {
			return array('state' => 'kept', 'note' => '', 'taxClassId' => $current);
		}

		// The first one, as the prices step and the tax class list order them
		$taxClasses = array_values((array) KenedoModel::getModel('ConfigboxModelTaxClasses')->getRecords());
		$taxClassId = $taxClasses ? (int) $taxClasses[0]->id : 0;

		KenedoObserver::triggerEvent('onConfigboxImportDefaultTaxClass', array(&$taxClassId, (int) $productId));

		if ($taxClassId <= 0) {
			ConfigboxProductTransferHelper::logProblem('Product import: product '.(int) $productId.' has no tax class and this site has none to give it - it is taxed at 0 %.');
			return array('state' => 'none', 'taxClassId' => 0,
				'note' => KText::_('PRODUCT_IMPORT_NO_TAX_CLASS', 'No tax class: this site has none, so the product is sold without VAT (0 %). Create a tax class under Tax classes and assign it to the product.'));
		}

		$db->setPreparedQuery("UPDATE `#__cbx_products` SET `taxclass_id` = :class WHERE `id` = :id", array('class' => $taxClassId, 'id' => (int) $productId));
		$db->query();

		$title = '';
		foreach ($taxClasses as $record) {
			if ((int) $record->id === $taxClassId) {
				$title = (string) $record->title;
			}
		}

		ConfigboxProductTransferHelper::trace('Product import: product '.(int) $productId.' came without a tax class - it got the default tax class '.$taxClassId.'.');

		return array('state' => 'default', 'taxClassId' => $taxClassId,
			'note' => sprintf(KText::_('PRODUCT_IMPORT_DEFAULT_TAX_CLASS', 'No tax class came with the product, so it has the store’s default tax class “%s”. Change it on the product if it needs another one.'), ($title !== '') ? $title : '#'.$taxClassId));
	}

	/**
	 * What pass one brought into existence, per model, for the log.
	 *
	 * A count per model rather than a total: "13 Questions, 0 Answers" is a diagnosis, and it is one no
	 * exception ever reports because nothing failed - the package simply did not carry them.
	 *
	 * @param array $created As [modelName => [oldId => newId]]
	 * @return string
	 */
	protected static function describeCreated(array $created) {

		$parts = array();

		foreach ($created as $modelName => $mapping) {
			$parts[] = count($mapping).' '.ConfigboxProductTransferHelper::getShortModelName($modelName);
		}

		return $parts ? implode(', ', $parts) : 'nothing';

	}

	// ---------------------------------------------------------------------------------------------
	// Pass one - create records
	// ---------------------------------------------------------------------------------------------

	/**
	 * Creates one record and everything hanging off it, depth first.
	 *
	 * @param array       $node
	 * @param string      $mode
	 * @param string      $filesBaseDir
	 * @param array       $resolvedReferences
	 * @param int|null    $parentId  ID the parent record ended up with, for the foreign key
	 * @param array       $created   Collected as [modelName => [oldId => newId]]
	 * @param array       $reassignIds
	 * @param array       $relation  The relation this node arrives through, AS THIS INSTALL DECLARES
	 *                               IT: 'model' is the class the node must be of, 'foreignKey' the
	 *                               property on it that points back at the parent (NULL at the root).
	 * @return int|null The ID this record ended up with; NULL when it was left out (a customer group this site lacks)
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	protected static function importNode(array $node, $mode, $filesBaseDir, array $resolvedReferences, $parentId, array &$created, array $reassignIds, array $relation) {

		// The key of $created and what the relation is compared with: the class under the namespace
		$modelName = \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore((string) $node['modelName']);

		// WHAT AN IMPORT MAY CREATE IS DECIDED BY THE MODEL PROPERTIES, NOT BY A LIST OF MODEL NAMES.
		// Every node arrives here through a relation THIS install's models declare - the products model
		// at the root, getChildModel() for child records, a childentries property whose exportWithParent
		// says its records travel - and the node must be of the model that relation names. The package's
		// own claims decide nothing: it can name any model it likes, and a tax class or customer group
		// is never created because no relation on the way down from a product names those models. A
		// customization's child models pass the same test, because the customization's own property
		// declarations ARE the test - which a hardcoded list of stock models got wrong: it refused
		// records the property-driven export had legitimately put in the package.
		//
		// Compared as classes, not as texts: PHP class names are case-insensitive, the package's spelling comes
		// from whatever the source install wrote, and a relation of a store's own property type may still name
		// its model the way it was named before the namespaces.
		if (!\Rovexo\CbxCore\Framework\Compat\NewNames::same((string) $modelName, (string) $relation['model'])) {
			throw KenedoSystemException::logged('The package asks to create a "'.$modelName.'" record where this '
				.'install\'s models allow only "'.$relation['model'].'" records - refusing to create it.');
		}

		$model = KenedoModel::getModel($modelName);
		$tableKey = $model->getTableKey();

		$sourceId = (int)($node['record'][$tableKey] ?? 0);

		if (!$sourceId) {
			throw KenedoSystemException::logged('A '.$modelName.' record in the package has no ID.');
		}

		// EVERY LEVEL NAMES ITSELF ON THE WAY UP. Without this a failure four levels down arrives as
		// "import of product 3010719 in exact mode: A system error occurred", and the one thing needed to
		// act on it - WHICH record - is the one thing missing. addContext exists for precisely this shape
		// (the copy path recurses the same way, and its docblock is about this problem); the trail then
		// reads "import of product 20931 -> import of Pages ID 71 -> import of Questions ID 402 -> ...".
		//
		// The wrap covers the recursion as well as the local work, so the intermediate levels appear too.
		// A page is what an operator can go and look at; "some answer somewhere" is not.
		try {

		// Let the properties build the data object from the package's record. This is what puts a
		// translatable field back under its per-language keys and hands a file property the extracted
		// file to store. @see KenedoModel::getDataFromTransferRecord
		$data = $model->getDataFromTransferRecord(
			$node['record'],
			$node['propertyFilePaths'] ?? array(),
			$filesBaseDir
		);

		// Re-aim the references this record holds that point OUT of the package, using what validation
		// resolved against this install. References pointing INTO the package are left alone here -
		// they are handled by the parent key below and by pass two.
		$missing = self::applyResolvedReferences($data, $node, $model, $resolvedReferences);

		// A record that cannot exist without something this site does not have (a sales partner rate for a
		// customer group the shop lacks) is left out, with what hangs below it. Storing it anyway wrote NULL
		// into a NOT NULL column and rolled back the whole product as "a system error". Never the root: the
		// product itself is what the operator asked for.
		if ($missing && $parentId !== NULL) {
			foreach ($missing as $reference) {
				ConfigboxProductTransferHelper::logProblem('Product import: left out '
					.ConfigboxProductTransferHelper::getShortModelName($modelName).' '.$sourceId.' - it needs the '
					.ConfigboxProductTransferHelper::getShortModelName($reference['model']).' "'.($reference['displayValue'] ?? '#'.$reference['id'])
					.'", which this site does not have.');
			}
			return NULL;
		}

		// Calculation keys are left EMPTY here and filled in by pass two.
		//
		// The package's value is the calculation's ID ON THE SOURCE, and these columns are real foreign
		// keys into #__cbx_calculations. Nothing has created the calculations yet - questions are
		// created before importCalculations() runs - so writing the source's ID now is writing a key to
		// a row that does not exist, and MySQL refuses it:
		//
		//   Cannot add or update a child row: a foreign key constraint fails
		//   (`cbx_questions`, CONSTRAINT `..._ibfk_3` FOREIGN KEY (`calcmodel_id_max_val`))
		//
		// This hid behind the round-trip test for as long as source and target were the SAME site,
		// where the source's IDs happen to exist. It is not specific to exact mode: a 'new' import into
		// a different install would have failed the same way, on the first question carrying a
		// calculation.
		self::clearCalculationKeys($data, $model);

		// The foreign key to the parent - named by the relation the node arrived through, so a
		// customization's childentries carries its own foreignKeyField without this code knowing it
		// exists. Set from the ID the parent actually got rather than from the package, which is the
		// whole point of importing children after their parent.
		if ($parentId !== NULL && !empty($relation['foreignKey'])) {

			$foreignKey = $relation['foreignKey'];

			$properties = $model->getProperties();

			// A relation naming a key the child model does not have is a model misconfiguration, and
			// storing anyway would land the record without its parent - present, invisible, and wrong
			// in a way nothing reports. Refusing rolls the import back whole.
			if (!isset($properties[$foreignKey])) {
				throw KenedoSystemException::logged('The relation that admits this '.$modelName.' record names '
					.'foreign key "'.$foreignKey.'", which is not a property of that model - the record would be '
					.'created without its parent key.');
			}

			$data->{$foreignKey} = $parentId;

		}

		$newId = self::storeRecord($model, $data, $mode, $sourceId, $reassignIds);

		ConfigboxProductTransferHelper::trace('Product import: '
			.ConfigboxProductTransferHelper::getShortModelName($modelName).' '.$sourceId.' -> '.$newId
			.($newId !== $sourceId && $mode === self::MODE_EXACT ? ' (reassigned)' : '').'.');

		$created[$modelName][$sourceId] = $newId;

		// Recorded under BOTH spellings of the model name, exactly as a copy does - the rule and
		// calculation rewriting reads the mapping under whichever name its call site was written with.
		KenedoModel::recordCopyId($model->getModelName(), $sourceId, $newId);

		// Each child is admitted through the relation this install declares for its position - the
		// same two shapes the export walked on the source. @see KenedoModel::getExportData
		$childModelName = $model->getChildModel();
		$childRelation = NULL;

		if ($childModelName) {
			$childRelation = array(
				'model'      => \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore(KenedoModel::getModel($childModelName)),
				'foreignKey' => $model->getChildModelForeignKey(),
			);
		}

		foreach ($node['childRecords'] ?? array() as $childNode) {

			if ($childRelation === NULL) {
				throw KenedoSystemException::logged('The package hangs "'.($childNode['modelName'] ?? '?').'" child '
					.'records off a '.$modelName.' record, but that model declares no child model on this install.');
			}

			self::importNode($childNode, $mode, $filesBaseDir, $resolvedReferences, $newId, $created, $reassignIds, $childRelation);
		}

		$properties = $model->getProperties();

		foreach ($node['propertyChildEntries'] ?? array() as $propertyName => $entryNodes) {

			$property = $properties[$propertyName] ?? NULL;
			$entryRelation = $property ? $property->getTransferChildRelation() : NULL;

			// NULL is the property's refusal, and both of its reasons end the same way: the property
			// does not exist here (the source had a customization this install lacks), or it exists but
			// its records do not travel (exportWithParent false, or no parent relation at all). Creating
			// the records anyway would be exactly the "quietly create whatever the package says"
			// behaviour this gate exists to prevent - and the transaction makes the refusal whole.
			if ($entryRelation === NULL) {
				throw KenedoSystemException::logged('The package hangs records off property "'.$propertyName.'" of '
					.$modelName.', which on this install '.($property === NULL ? 'does not exist' : 'does not let records travel in a package').'.');
			}

			foreach ($entryNodes as $entryNode) {
				self::importNode($entryNode, $mode, $filesBaseDir, $resolvedReferences, $newId, $created, $reassignIds, $entryRelation);
			}

		}

		return $newId;

		}
		catch (Throwable $e) {

			$context = 'import of '.ConfigboxProductTransferHelper::getShortModelName($modelName).' ID '.$sourceId;

			// A KenedoException already carries its reason and, if it is a system one, the identifier of
			// the log entry holding the query - so it only needs the context. Anything else is wrapped
			// once, at the innermost level that knows anything, which is what puts the file, line and
			// trace in the log.
			if ($e instanceof KenedoException) {
				throw $e->addContext($context);
			}

			throw KenedoSystemException::fromException($e, $context);

		}

	}

	/**
	 * Empties the record's calculation keys before it is first written.
	 *
	 * Pass two puts them back, reading the ID from the PACKAGE rather than from the row, so clearing
	 * them here loses nothing. @see remapRulesAndCalculationProperties
	 *
	 * Rules and override columns are deliberately NOT cleared: they are text and JSON columns with no
	 * foreign key behind them, so carrying the source's IDs until pass two rewrites them is harmless.
	 *
	 * @param object      $data
	 * @param KenedoModel $model
	 * @return void
	 */
	protected static function clearCalculationKeys($data, KenedoModel $model) {

		foreach ($model->getProperties() as $property) {

			if (!is_a($property, 'KenedoPropertyCalculation')) {
				continue;
			}

			if (property_exists($data, $property->propertyName)) {
				$data->{$property->propertyName} = NULL;
			}

		}

	}

	/**
	 * Stores a record, giving it the ID the mode calls for.
	 *
	 * In 'new' mode this is an ordinary insert. In 'exact' mode the record has to end up under a
	 * PARTICULAR ID, which store() cannot do on its own - it treats a set key as "update this" and an
	 * unset one as "insert and assign". So when the target has no such row yet, a row with that ID is
	 * laid down first and store() then fills it in as an update.
	 *
	 * Going through store() rather than writing the row directly is deliberate: translatable values
	 * live in a separate strings table and uploaded files have to be moved into place, and both are
	 * property-level work that a direct insert would skip.
	 *
	 * @param KenedoModel $model
	 * @param object      $data
	 * @param string      $mode
	 * @param int         $sourceId
	 * @return int
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	/**
	 * Was this record's ID claimed by another product here, so that it must get a new one?
	 *
	 * CHECKED UNDER BOTH SPELLINGS OF THE MODEL NAME. Validation keys the set by the model's CLASS
	 * ('ConfigboxModelQuestions'), because that is what the package's `ownedIds` are keyed by, while
	 * KenedoModel::getModelName() returns the short lowercase form ('questions'). Matching only the
	 * short one silently found nothing, the reassignment never happened, and the import went right on
	 * overwriting the other product's question - which is exactly what the check caught.
	 *
	 * @param KenedoModel $model
	 * @param int         $sourceId
	 * @param array       $reassignIds
	 * @return bool
	 */
	protected static function isReassigned(KenedoModel $model, $sourceId, array $reassignIds) {

		foreach (array(\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model), $model->getModelName()) as $name) {
			if (in_array((int)$sourceId, array_map('intval', $reassignIds[$name] ?? array()), true)) {
				return true;
			}
		}

		return false;

	}

	/**
	 * The ID a record is written to in exact mode: its own, or the one the import was told (`targetIds`).
	 *
	 * @param string $modelClass
	 * @param int    $sourceId
	 * @return int|null NULL for a new one
	 */
	protected static function getTargetId($modelClass, $sourceId) {

		$targetIds = self::$options['targetIds'];

		if (!$targetIds) {
			return (int) $sourceId;
		}

		return isset($targetIds[$modelClass][$sourceId]) ? (int) $targetIds[$modelClass][$sourceId] : NULL;

	}

	protected static function storeRecord(KenedoModel $model, $data, $mode, $sourceId, array $reassignIds = array()) {

		$tableKey = $model->getTableKey();

		// A RECORD WHOSE ID BELONGS TO SOMEBODY ELSE HERE gets a new one, even in exact mode. Validation
		// worked out which those are (ConfigboxProductTransferValidationHelper::checkIdOwnership) and the
		// operator agreed to it; without this the import would write over another product's question.
		//
		// Nothing else has to change for the references to follow. Pass one records every id through
		// KenedoModel::recordCopyId() in BOTH modes, and pass two re-aims rules, formulas, matrix axes,
		// calculation keys and override columns from that mapping - so exact mode's mapping is simply the
		// identity, and this turns it into a PARTIAL identity. Child rows get their parent key from the
		// new id too, because importNode passes it down.
		$reassigned = self::isReassigned($model, $sourceId, $reassignIds);

		$targetId = ($mode === self::MODE_NEW || $reassigned) ? NULL : self::getTargetId(\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model), $sourceId);

		$data->{$tableKey} = $targetId;

		foreach ($model->getProperties() as $property) {
			$property->keepOwnFileName($data, $targetId);
		}

		if ($targetId !== NULL && !self::rowExists($model->getTableName(), $tableKey, $targetId)) {
			self::insertPlaceholderRow($model, $data, $targetId);
		}

		// A URL segment already in use has to become a different one. store() applies no model-level
		// validation - validateData() is the controller's job - so without this an import happily
		// created a second product carrying an existing product's segment: two products, one URL, and
		// a storefront that can route only one of them.
		//
		// Made unique rather than refused, and only in 'new' mode. A 'new' import is explicitly asking
		// for another product, so a colliding segment is a naming detail to settle, not a reason to
		// throw the import away. In 'exact' mode the product IS the one that holds the segment, so
		// there is nothing to avoid.
		if ($mode === self::MODE_NEW || self::$options['uniqueSegments']) {
			self::makeUrlSegmentsUnique($model, $data);
		}

		// store() answers `true`, not the ID - on an insert it puts the new key ON THE DATA OBJECT.
		// Reading its return value as an ID yields `true`, which then travels into the ID mapping and
		// gets written into foreign key columns as 1.
		$model->store($data);

		$newId = (int)$data->{$tableKey};

		if (!$newId) {
			throw KenedoSystemException::logged('Storing a '.\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model).' record from the package produced no ID.');
		}

		return $newId;

	}

	/**
	 * Gives every translatable URL-segment field a value no other record of this model is using.
	 *
	 * Only models that HAVE such a field are affected - the segment is the `label` property, and a
	 * model without one is left alone. The suffix is appended per language, because the segments are
	 * per language and only the colliding ones need changing.
	 *
	 * @param KenedoModel $model
	 * @param object      $data
	 * @return void
	 */
	protected static function makeUrlSegmentsUnique(KenedoModel $model, $data) {

		$properties = $model->getProperties();

		if (!isset($properties['label']) || !is_a($properties['label'], 'KenedoPropertyTranslatable')) {
			return;
		}

		$langType = $properties['label']->getPropertyDefinition('langType');

		if (!$langType) {
			return;
		}

		$db = KenedoPlatform::getDb();

		foreach (KenedoLanguageHelper::getActiveLanguages() as $language) {

			$key = KenedoLanguageHelper::getTranslationKey('label', $language->tag);
			$segment = $data->{$key} ?? '';

			if ($segment === '' || $segment === NULL) {
				continue;
			}

			$candidate = $segment;
			$suffix = 1;

			while (self::urlSegmentTaken($langType, $language->tag, $candidate, (int) ($data->{$model->getTableKey()} ?? 0))) {
				$suffix++;
				$candidate = $segment.'-'.$suffix;
			}

			if ($candidate !== $segment) {
				ConfigboxProductTransferHelper::logProblem('Product import: URL segment "'.$segment.'" ('.$language->tag
					.') is already in use here, so the imported record gets "'.$candidate.'".');
				$data->{$key} = $candidate;
			}

		}

	}

	/**
	 * @param int    $langType
	 * @param string $languageTag
	 * @param string $segment
	 * @param int    $ownId The record that wants it, 0 for a new one
	 * @return bool
	 */
	protected static function urlSegmentTaken($langType, $languageTag, $segment, $ownId = 0) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery(
			"SELECT COUNT(*) FROM `#__cbx_strings` WHERE `type` = :langType AND `language_tag` = :tag AND `text` = :segment AND `key` <> :ownId",
			array('langType' => (int)$langType, 'tag' => $languageTag, 'segment' => $segment, 'ownId' => (int)$ownId)
		);

		return (int)$db->loadResult() > 0;

	}

	/**
	 * Lays down a row under a specific ID so store() can update it.
	 *
	 * The row is built from the properties' own base-table keys, so every NOT NULL column the model
	 * knows about is filled from the package rather than left to the column default - a bare
	 * `INSERT (id)` would be rejected by any table with a NOT NULL column that has none.
	 *
	 * @param KenedoModel $model
	 * @param object      $data
	 * @param int         $id
	 * @return void
	 */
	protected static function insertPlaceholderRow(KenedoModel $model, $data, $id) {

		$db = KenedoPlatform::getDb();

		$row = new stdClass();

		foreach ($model->getProperties() as $property) {
			foreach ($property->getDataKeysForBaseTable($data) as $key) {
				if (property_exists($data, $key)) {
					$row->{$key} = $data->{$key};
				}
			}
		}

		$row->{$model->getTableKey()} = $id;

		$db->insertObject($model->getTableName(), $row, $model->getTableKey());

	}

	/**
	 * @param string $tableName
	 * @param string $keyColumn
	 * @param int    $id
	 * @return bool
	 */
	protected static function rowExists($tableName, $keyColumn, $id) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery(
			"SELECT COUNT(*) FROM `".$tableName."` WHERE `".$keyColumn."` = :id",
			array('id' => (int)$id)
		);

		return (int)$db->loadResult() > 0;

	}

	/**
	 * Points this record's outward references at the target install's own records.
	 *
	 * AN UNRESOLVED REFERENCE IS CLEARED, NOT LEFT AS IT WAS. The package holds the ID the record had
	 * on the SOURCE, and that number means something else here - importing a product whose tax class
	 * this site does not have would otherwise silently attach it to whichever tax class happens to
	 * hold that ID, at whatever rate. Validation promises the operator that field "will be left
	 * empty"; this is what keeps the promise.
	 *
	 * Only where the column allows NULL. A NOT NULL column keeps the package's value and says so in
	 * the log - it cannot be emptied, and a required reference would have been a blocker at
	 * validation rather than reaching here.
	 *
	 * Except a required reference to a model of SKIPPABLE_REFERENCE_MODELS: validation lets it through,
	 * and it is handed back so that the record is left out.
	 *
	 * @param object      $data
	 * @param array       $node
	 * @param KenedoModel $model
	 * @param array       $resolvedReferences
	 * @return array[] The required references nothing here resolves that leave the record out (see above)
	 */
	protected static function applyResolvedReferences($data, array $node, KenedoModel $model, array $resolvedReferences) {

		$missing = array();

		foreach ($node['references'] ?? array() as $propertyName => $reference) {

			// A pseudo join stores a string key that means the same on both installs - nothing to
			// re-aim. Whether the target actually has it is validation's business.
			if (!empty($reference['isPseudo'])) {
				continue;
			}

			$referencedModel = $reference['model'];

			// A property whose value holds references in a shape of its own applies the resolution
			// itself - replacing its value with a flat list of ids, as a multiselect wants, would
			// destroy that shape. @see KenedoProperty::applyResolvedTransferReferences
			if (!empty($reference['ownsValue'])) {
				$properties = $model->getProperties();
				if (isset($properties[$propertyName])) {
					$properties[$propertyName]->applyResolvedTransferReferences($data, $reference, $resolvedReferences[$referencedModel] ?? array());
				}
				continue;
			}

			// A multiselect holds many references, each resolved separately. An assignment whose target
			// does not exist here is DROPPED rather than carried across as a number: putting the product
			// in whatever list happens to hold that ID on this site is worse than not assigning it, and
			// validation has already told the operator which ones went.
			if (!empty($reference['isMulti'])) {

				$resolved = array();

				foreach ($reference['ids'] as $assignedId) {
					if (isset($resolvedReferences[$referencedModel][$assignedId])) {
						$resolved[] = $resolvedReferences[$referencedModel][$assignedId];
					}
				}

				$data->{$propertyName} = $resolved;

				continue;

			}

			$sourceId = $reference['id'];

			if (isset($resolvedReferences[$referencedModel][$sourceId])) {
				$data->{$propertyName} = $resolvedReferences[$referencedModel][$sourceId];
				continue;
			}

			// Nothing on this site answers to that name. @see the note above for why the source's ID
			// must not survive.
			if (!empty($reference['required']) && self::isSkippableReference($referencedModel)) {
				$missing[] = $reference;
				continue;
			}

			$properties = $model->getProperties();
			$property = $properties[$propertyName] ?? NULL;

			if ($property && $property->getNullable()) {
				$data->{$propertyName} = NULL;
			}
			else {
				ConfigboxProductTransferHelper::logProblem('Product import: '.$model->getModelName().'.'.$propertyName
					.' references '.$referencedModel.' #'.$sourceId.', which does not exist here, but the column is '
					.'NOT NULL - leaving the package\'s value. It will point at whatever holds that ID on this site.');
			}

		}

		return $missing;

	}

	// ---------------------------------------------------------------------------------------------
	// Pass one - calculations
	// ---------------------------------------------------------------------------------------------

	/**
	 * Recreates the package's calculations and their type-specific definitions.
	 *
	 * The definitions are written with their references still pointing at the source's IDs; pass two
	 * re-aims them, once every question and answer exists.
	 *
	 * @param array  $package
	 * @param string $mode
	 * @param array  $created
	 * @param array  $reassignIds
	 * @return void
	 */
	protected static function importCalculations(array $package, $mode, array &$created, array $reassignIds = array()) {

		$db = KenedoPlatform::getDb();

		$productId = $created[\Rovexo\CbxCore\Catalog\Models\ProductsModel::class][$package['productId']] ?? NULL;

		$model = KenedoModel::getModel('ConfigboxModelCalculations');
		$targetIds = array();

		foreach ($package['calculations'] as $calculation) {
			$id = (int) $calculation['record']['id'];
			$targetIds[$id] = ($mode === self::MODE_NEW || self::isReassigned($model, $id, $reassignIds)) ? NULL : self::getTargetId(\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model), $id);
		}

		// EXACT MODE CLEARS THE DEFINITIONS OF ALL OF THEM BEFORE WRITING ANY, because they refer to each
		// other - a price table multiplied by a quantity-discount matrix, a matrix whose axis is a
		// calculation - through real foreign keys.
		//
		// The rows of #__cbx_calculations themselves STAY and are written over, with the product they
		// belong to left as it is. A question of another
		// product may use the same calculation, and that key is ON DELETE SET NULL: deleting the row and
		// putting it back took the other product's price away without a word.
		self::deleteCalculationPayloads(array_filter($targetIds));

		foreach ($package['calculations'] as $calculation) {

			$sourceId = (int)$calculation['record']['id'];

			$row = new stdClass();
			$row->name = $calculation['record']['name'];
			$row->type = $calculation['record']['type'];

			// A calculation that belonged to the exported product belongs to the imported one. One that
			// belonged to no product (most do not - the column is nullable and was long unused) stays
			// unowned rather than being adopted.
			$row->product_id = !empty($calculation['record']['product_id']) ? $productId : NULL;

			$row->id = $targetIds[$sourceId];

			if ($row->id !== NULL && self::rowExists('#__cbx_calculations', 'id', $row->id)) {
				self::updateColumns('#__cbx_calculations', 'id', $row->id, array('name' => $row->name, 'type' => $row->type));
			}
			else {
				$db->insertObject('#__cbx_calculations', $row, 'id');
			}

			$newId = (int)$row->id;

			$created[\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class][$sourceId] = $newId;
			KenedoModel::recordCopyId('calculations', $sourceId, $newId);

			self::insertCalculationPayload($calculation, $newId);

		}

	}

	/**
	 * Writes the type-specific half of a calculation.
	 *
	 * EVERY FOREIGN KEY IN THE PAYLOAD IS NULLED HERE and set by pass two. A matrix names its axis
	 * questions and its axis calculations, a code calculation names up to four questions - all real
	 * foreign keys, all holding the ID the record had ON THE SOURCE. Inserting them verbatim is
	 * inserting a key to a row that does not exist here, and the database refuses it:
	 *
	 *   Cannot add or update a child row: a foreign key constraint fails
	 *   (`cbx_calculation_matrices`, CONSTRAINT `..._ibfk_9` FOREIGN KEY (`row_question_id`))
	 *
	 * Same blind spot as the record-level calculation keys: on ONE site the source's IDs happen to
	 * exist, so a round trip never sees it. This one was found by importing into a second install.
	 *
	 * The formula's `calc` column and the matrix data coordinates carry no foreign key, so they go in
	 * as they are and pass two rewrites them in place.
	 *
	 * @param array $calculation
	 * @param int   $newId
	 * @return void
	 */
	protected static function insertCalculationPayload(array $calculation, $newId) {

		$db = KenedoPlatform::getDb();
		$payload = $calculation['payload'];

		if (!empty($payload['formula'])) {
			$row = (object)$payload['formula'];
			$row->id = $newId;
			$db->insertObject('#__cbx_calculation_formulas', $row, 'id');
		}

		if (!empty($payload['code'])) {

			$row = (object)$payload['code'];
			$row->id = $newId;

			foreach (array('question_id_a', 'question_id_b', 'question_id_c', 'question_id_d') as $key) {
				$row->{$key} = NULL;
			}

			$db->insertObject('#__cbx_calculation_codes', $row, 'id');

		}

		if (!empty($payload['matrix'])) {

			$row = (object)$payload['matrix'];
			$row->id = $newId;

			foreach (array(
				'row_question_id', 'column_question_id', 'multiquestionid',
				'column_calc_id', 'row_calc_id', 'calcmodel_id_multi',
			) as $key) {
				$row->{$key} = NULL;
			}

			$db->insertObject('#__cbx_calculation_matrices', $row, 'id');

		}

		foreach ($payload['matrixData'] ?? array() as $dataRow) {
			$row = (object)$dataRow;
			$row->id = $newId;
			$db->insertObject('#__cbx_calculation_matrices_data', $row, 'id');
		}

	}

	/**
	 * Removes the type-specific rows of calculations that an exact import is about to write again.
	 *
	 * @param int[] $calculationIds
	 * @return void
	 */
	protected static function deleteCalculationPayloads(array $calculationIds) {

		if (!$calculationIds) {
			return;
		}

		$db = KenedoPlatform::getDb();

		foreach (array('calculation_formulas', 'calculation_codes', 'calculation_matrices_data', 'calculation_matrices') as $table) {
			$db->setPreparedQuery("DELETE FROM `#__cbx_".$table."` WHERE `id` IN (:ids)", array('ids' => array_values(array_map('intval', $calculationIds))));
			$db->query();
		}

	}

	// ---------------------------------------------------------------------------------------------
	// Pass two - re-aim everything that points at what we just created
	// ---------------------------------------------------------------------------------------------

	/**
	 * Rewrites every stored reference so it names the records this import created.
	 *
	 * In 'exact' mode the mapping is the identity - a record kept its ID - so this rewrites everything
	 * to the value it already had. That is deliberate rather than wasteful: it means the two modes
	 * share one code path and there is no second, less-travelled branch to be wrong.
	 *
	 * @param array $package
	 * @param array $created
	 * @return void
	 */
	protected static function remapReferences(array $package, array $created, array $resolvedReferences) {

		$copyIds = KenedoModel::$copyIds;

		self::remapRulesAndCalculationProperties($package['tree'], $created, $copyIds, $resolvedReferences, $package['ownedIds'] ?? array());

		foreach ($package['calculations'] as $calculation) {

			$newId = $created[\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class][$calculation['record']['id']] ?? NULL;

			if ($newId === NULL) {
				continue;
			}

			self::remapCalculationDefinition($calculation, $newId, $copyIds);

		}

	}

	/**
	 * Walks the record tree rewriting rule columns, calculation foreign keys and override columns.
	 *
	 * @param array $node
	 * @param array $created
	 * @param array $copyIds
	 * @return void
	 */
	protected static function remapRulesAndCalculationProperties(array $node, array $created, array $copyIds, array $resolvedReferences, array $ownedIds = array()) {

		$modelName = $node['modelName'];
		$model = KenedoModel::getModel($modelName);
		$tableKey = $model->getTableKey();

		$sourceId = (int)($node['record'][$tableKey] ?? 0);
		$newId = $created[$modelName][$sourceId] ?? NULL;

		if ($newId !== NULL) {

			// A JOIN THAT POINTS INTO THE PACKAGE but is not the parent key - a materials row naming
			// its group, a grid row naming its axis question - is re-aimed from the id map like a
			// rule's answer ids are. Pass one could not resolve it (nothing else was known) and left it
			// empty, in either mode. The export classified the
			// reference as owned (@see ConfigboxProductTransferHelper::classifyReferences) exactly
			// when the referenced record is in the package, so the same test decides here.
			foreach ($node['references'] ?? array() as $propertyName => $reference) {

				if (!empty($reference['isPseudo']) || !empty($reference['isMulti']) || empty($reference['id'])) {
					continue;
				}

				$referencedModel = (string) $reference['model'];

				$isOwned = isset($ownedIds[$referencedModel]) && in_array((int) $reference['id'], array_map('intval', $ownedIds[$referencedModel]), true);

				if (!$isOwned) {
					continue;
				}

				$properties = $model->getProperties();

				if (!isset($properties[$propertyName]) || !is_a($properties[$propertyName], 'KenedoPropertyJoin')) {
					continue;
				}

				$targetId = KenedoModel::getCopiedId($copyIds, KenedoModel::getModel($referencedModel)->getModelName(), (int) $reference['id']);

				// WRITTEN EVEN WHEN THE ID DID NOT CHANGE. Pass one cannot know the record it points at
				// (applyResolvedReferences() clears a reference nothing on this site resolves, and an
				// owned one is resolved by nobody), so the column arrives here EMPTY - not holding the
				// source's id. In exact mode the map is the identity, and skipping "unchanged" ids left
				// every materials row of an exact import without its group, so the group's promise
				// ("exactly one of its rows") failed with 0 rows.
				if (empty($targetId)) {
					continue;
				}

				$storage = self::getPropertyStorage($properties[$propertyName], $model);

				if (!empty($storage['isExternal']) || (bool) $properties[$propertyName]->getPropertyDefinition('storeExternally')) {
					self::upsertColumns($storage['tableName'], $storage['keyColumn'], $newId, array($properties[$propertyName]->getTableColumnName() => (int) $targetId));
				}
				else {
					self::updateColumns($storage['tableName'], $storage['keyColumn'], $newId, array($properties[$propertyName]->getTableColumnName() => (int) $targetId));
				}

			}

			// COLUMNS BUCKETED BY THE TABLE THEY ACTUALLY LIVE IN. A property declared storeExternally
			// is not a column on the model's own table at all - it lives in the side table its
			// definition names, keyed on the record's ID there - so writing it to the base table is
			// refused outright ("Unknown column 'stab_horizontal_calc_id' in 'field list'") and rolls
			// the whole import back. Pass one never had the problem because it goes through the model,
			// which asks each property where its data belongs; pass two builds its own UPDATEs and so
			// has to ask the same question. @see self::getPropertyStorage()
			$updatesByTable = array();

			foreach ($model->getProperties() as $property) {

				$value = $node['record'][$property->propertyName] ?? NULL;

				// WHETHER TO WRITE IS A SEPARATE QUESTION FROM WHAT TO WRITE, and the two must not be
				// collapsed into "write it unless it came back NULL". A calculation property writes
				// NULL DELIBERATELY when nothing on this install answers to the source's calculation -
				// that NULL is what stops the source install's id from surviving in a foreign key.
				// Rule and override properties are the opposite: NULL from them means "nothing to
				// rewrite", and writing it would erase a perfectly good rule.
				$rewritten = NULL;
				$hasUpdate = false;

				if (is_a($property, 'KenedoPropertyRule')) {
					$rewritten = self::remapJsonReferences($value, $copyIds);
					$hasUpdate = ($rewritten !== NULL);
				}
				elseif (is_a($property, 'KenedoPropertyCalculation')) {
					if (!empty($value)) {
						$rewritten = KenedoModel::getCopiedId($copyIds, 'calculations', (int)$value);
						$hasUpdate = true;
					}
				}
				elseif (is_a($property, 'KenedoPropertyCalculationOverride') || is_a($property, 'KenedoPropertyGroupPrice')) {
					$rewritten = self::remapOverrides($value, $copyIds, $resolvedReferences);
					$hasUpdate = ($rewritten !== NULL);
				}
				else {
					// A property that keeps its references where the importer cannot see them
					// re-aims them itself. @see KenedoProperty::remapTransferReferences
					$property->remapTransferReferences((int) $newId, $value, $copyIds, $resolvedReferences);
				}

				if ($hasUpdate === false) {
					continue;
				}

				$storage = self::getPropertyStorage($property, $model);

				$updatesByTable[$storage['tableName']]['keyColumn'] = $storage['keyColumn'];
				$updatesByTable[$storage['tableName']]['isExternal'] = (bool) $property->getPropertyDefinition('storeExternally');
				$updatesByTable[$storage['tableName']]['updates'][$property->getTableColumnName()] = $rewritten;

			}

			foreach ($updatesByTable as $tableName => $bucket) {

				// A SIDE TABLE IS WRITTEN AS AN UPSERT, not as an UPDATE that trusts a row to be there.
				// Today one always is - pass one goes through the model, and KenedoProperty::store()
				// inserts a side-table row for every record of the model whether the property applies to
				// it or not. But if that ever stops holding, an UPDATE matches zero rows, the reference
				// is dropped, and NOTHING in pass two notices: the import reports success and the
				// customization's calculation is simply gone. Same shape as writing to the wrong table,
				// only silent. The row's own key is all the INSERT half needs, which is exactly what
				// store() writes.
				if ($bucket['isExternal']) {
					self::upsertColumns($tableName, $bucket['keyColumn'], $newId, $bucket['updates']);
				}
				else {
					self::updateColumns($tableName, $bucket['keyColumn'], $newId, $bucket['updates']);
				}

			}

		}

		foreach ($node['childRecords'] ?? array() as $childNode) {
			self::remapRulesAndCalculationProperties($childNode, $created, $copyIds, $resolvedReferences, $ownedIds);
		}

		foreach ($node['propertyChildEntries'] ?? array() as $entryNodes) {
			foreach ($entryNodes as $entryNode) {
				self::remapRulesAndCalculationProperties($entryNode, $created, $copyIds, $resolvedReferences, $ownedIds);
			}
		}

	}

	/**
	 * Re-aims a calculation's own definition: a formula's terms, a code's question columns and the
	 * question IDs named inside its code string, a matrix's axes and its answer coordinates.
	 *
	 * @param array $calculation
	 * @param int   $newId
	 * @param array $copyIds
	 * @return void
	 */
	protected static function remapCalculationDefinition(array $calculation, $newId, array $copyIds) {

		$payload = $calculation['payload'];

		if (!empty($payload['formula'])) {
			$rewritten = self::remapJsonReferences($payload['formula']['calc'] ?? NULL, $copyIds);
			if ($rewritten !== NULL) {
				self::updateColumns('#__cbx_calculation_formulas', 'id', $newId, array('calc' => $rewritten));
			}
		}

		if (!empty($payload['code'])) {

			$updates = array();

			foreach (array('question_id_a', 'question_id_b', 'question_id_c', 'question_id_d') as $key) {
				if (!empty($payload['code'][$key])) {
					$updates[$key] = KenedoModel::getCopiedId($copyIds, 'questions', (int)$payload['code'][$key]);
				}
			}

			$updates['code'] = self::remapCalculationCodeString($payload['code']['code'] ?? '', $copyIds);

			self::updateColumns('#__cbx_calculation_codes', 'id', $newId, $updates);

		}

		if (!empty($payload['matrix'])) {

			$updates = array();

			foreach (array('column_question_id', 'row_question_id', 'multiquestionid') as $key) {
				if (!empty($payload['matrix'][$key])) {
					$updates[$key] = KenedoModel::getCopiedId($copyIds, 'questions', (int)$payload['matrix'][$key]);
				}
			}

			foreach (array('column_calc_id', 'row_calc_id', 'calcmodel_id_multi') as $key) {
				if (!empty($payload['matrix'][$key])) {
					$updates[$key] = KenedoModel::getCopiedId($copyIds, 'calculations', (int)$payload['matrix'][$key]);
				}
			}

			if ($updates) {
				self::updateColumns('#__cbx_calculation_matrices', 'id', $newId, $updates);
			}

			self::remapMatrixCoordinates(
				$payload,
				$newId,
				$copyIds,
				$updates['row_question_id'] ?? NULL,
				$updates['column_question_id'] ?? NULL
			);

		}

	}

	/**
	 * Re-aims a matrix's x/y coordinates.
	 *
	 * A COORDINATE IS ONLY AN ANSWER ID WHEN ITS AXIS QUESTION HAS ANSWERS. An axis question that
	 * takes a value instead - a width in millimetres, a quantity - stores the customer's own numbers
	 * as the coordinates, and remapping those would turn "1400 mm" into whatever answer happens to
	 * have ID 1400. `row_type == 'question'` alone does NOT distinguish the two; only the presence of
	 * answers does, which is why the copy path checks the same thing.
	 *
	 * The check runs against the IMPORTED question, after its answers exist.
	 *
	 * @param array    $payload
	 * @param int      $newId
	 * @param array    $copyIds
	 * @param int|null $newRowQuestionId    The row axis question as imported
	 * @param int|null $newColumnQuestionId The column axis question as imported
	 * @return void
	 */
	protected static function remapMatrixCoordinates(array $payload, $newId, array $copyIds, $newRowQuestionId, $newColumnQuestionId) {

		$db = KenedoPlatform::getDb();

		$rowIsQuestion = (($payload['matrix']['row_type'] ?? '') === 'question')
			&& $newRowQuestionId
			&& self::questionHasAnswers($newRowQuestionId);

		$columnIsQuestion = (($payload['matrix']['column_type'] ?? '') === 'question')
			&& $newColumnQuestionId
			&& self::questionHasAnswers($newColumnQuestionId);

		if (!$rowIsQuestion && !$columnIsQuestion) {
			return;
		}

		// REWRITTEN WHOLESALE RATHER THAN ROW BY ROW. The coordinates are part of the primary key
		// (id, x, y), so updating one row at a time collides with a row that has not been remapped
		// yet - remapping y from 22969 to 1 fails with a duplicate key the moment some other row
		// already holds y = 1 with the same x. Which rows collide depends on the ID arithmetic, so it
		// is intermittent rather than reliably absent. Clearing the set and writing it back removes
		// the ordering problem instead of trying to sequence around it.
		$db->setPreparedQuery("DELETE FROM `#__cbx_calculation_matrices_data` WHERE `id` = :id", array('id' => (int)$newId));
		$db->query();

		foreach ($payload['matrixData'] ?? array() as $dataRow) {

			$row = (object)$dataRow;
			$row->id = (int)$newId;

			if ($rowIsQuestion && !empty($dataRow['y'])) {
				$row->y = KenedoModel::getCopiedId($copyIds, 'answers', (int)$dataRow['y']);
			}

			if ($columnIsQuestion && !empty($dataRow['x'])) {
				$row->x = KenedoModel::getCopiedId($copyIds, 'answers', (int)$dataRow['x']);
			}

			$db->insertObject('#__cbx_calculation_matrices_data', $row, 'id');

		}

	}

	/**
	 * Whether a question offers answers to pick from, as opposed to taking a typed value.
	 *
	 * Deliberately NOT memoized: the answers of the question being asked about were created moments
	 * ago in this same import, and a cache carried over from earlier in the request would answer for
	 * the state before that.
	 *
	 * @param int $questionId
	 * @return bool
	 */
	protected static function questionHasAnswers($questionId) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery(
			"SELECT COUNT(*) FROM `#__cbx_answers` WHERE `question_id` = :questionId",
			array('questionId' => (int)$questionId)
		);

		return (int)$db->loadResult() > 0;

	}

	/**
	 * Re-aims the question and calculation IDs named inside a code calculation's code string.
	 *
	 * @param string $code
	 * @param array  $copyIds
	 * @return string
	 */
	protected static function remapCalculationCodeString($code, array $copyIds) {

		// The question functions come from the model, not from a list repeated here. Both copies of
		// that list carried the retired CB3 names only, so a CB4 code calculation - the vocabulary
		// this engine actually evaluates - travelled with the SOURCE install's question IDs intact.
		// One list, one place to add to. @see ConfigboxModelCalcCodes::QUESTION_ID_FUNCTIONS
		$code = ConfigboxModelCalcCodes::remapQuestionIdsInCode($code, $copyIds);

		// Calculations differ from the copy path: an import points at the calculation it created from
		// the package, where a copy would make a new copy of the referenced one.
		return preg_replace_callback('/\bCalculation\(\s*(\d+)\s*\)/i', function($match) use ($copyIds) {
			return 'Calculation('.KenedoModel::getCopiedId($copyIds, 'calculations', (int)$match[1]).')';
		}, $code);

	}

	/**
	 * Rewrites the record IDs inside a stored rule or formula.
	 *
	 * The walk and the per-type knowledge live in ConfigboxRulesJsonHelper::remapReferences(), the
	 * same code product copy relies on for the question items - so the two paths cannot disagree
	 * about which values are ids. The one thing the import does differently from a copy is
	 * calculations: a copy CREATES copies of the calculations a formula names, the import points at
	 * the ones it already created from the package, and the helper handles that case itself.
	 *
	 * Older packages carry the pre-3.8.26 vocabulary (`selectedAnswer.id`, `fieldPath`, the `data`
	 * wrapper); the helper brings every item onto the current one before it remaps.
	 *
	 * @param string|null $json
	 * @param array       $copyIds
	 * @return string|null NULL when there was nothing to rewrite
	 */
	protected static function remapJsonReferences($json, array $copyIds) {
		return ConfigboxRulesJsonHelper::remapReferences($json, $copyIds);
	}

	/**
	 * Rewrites the calculation IDs inside an override column. Customer groups in those columns were
	 * re-aimed on the way in, by applyResolvedReferences.
	 *
	 * @param string|null $value
	 * @param array       $copyIds
	 * @return string|null
	 */
	protected static function remapOverrides($value, array $copyIds, array $resolvedReferences) {

		$overrides = ConfigboxProductTransferHelper::decodeOverrides($value);

		if (!$overrides) {
			return NULL;
		}

		$groupMap = $resolvedReferences[\Rovexo\CbxCore\Customer\Models\CustomerGroupsModel::class] ?? array();

		foreach ($overrides as &$override) {

			if (!empty($override['calculation_id'])) {
				$override['calculation_id'] = KenedoModel::getCopiedId($copyIds, 'calculations', (int)$override['calculation_id']);
			}

			// The customer group is an EXTERNAL reference living inside a JSON column, so nothing in the
			// join machinery reaches it - applyResolvedReferences only sees properties that report a
			// reference, and an override column reports none. It has to be re-aimed here, and here
			// specifically: this method rebuilds the column from the PACKAGE value, so a group remapped
			// on the way in would be overwritten by the source's ID a moment later.
			if (!empty($override['group_id']) && isset($groupMap[$override['group_id']])) {
				$override['group_id'] = $groupMap[$override['group_id']];
			}
			// A group this site does not have: the override is left out (validation said so). Kept, the
			// source's ID would price the product for whichever group holds that ID here.
			elseif (!empty($override['group_id'])) {
				$override = NULL;
			}

		}

		unset($override);

		return json_encode(array_values(array_filter($overrides, function($override) { return $override !== NULL; })));

	}

	/**
	 * Where one property's column lives: the table holding it, and the column keying that table to
	 * the record.
	 *
	 * For most properties that is the model's own table and its table key. A property declared
	 * `storeExternally` lives in the side table its definition names instead, keyed on
	 * `foreignTableKey` - which is how a customization adds fields without altering a core table.
	 *
	 * DELIBERATELY NOT KenedoProperty::getTableAlias(): that one does consult storeExternally, but it
	 * answers with the alias the property is JOINed under ('extension_questions'), not with the table
	 * name - useful in a SELECT, wrong in an UPDATE. And getTableColumnName() is no help either: it
	 * returns the bare property name and knows nothing about external storage, so the column name
	 * looks perfectly usable while the table it belongs to is a different one.
	 *
	 * @param KenedoProperty $property
	 * @param KenedoModel    $model
	 * @return array{tableName:string, keyColumn:string}
	 */
	protected static function getPropertyStorage(KenedoProperty $property, KenedoModel $model) {

		if ($property->getPropertyDefinition('storeExternally')) {
			return array(
				'tableName' => $property->getPropertyDefinition('foreignTableName'),
				'keyColumn' => $property->getPropertyDefinition('foreignTableKey'),
			);
		}

		return array(
			'tableName' => $model->getTableName(),
			'keyColumn' => $model->getTableKey(),
		);

	}

	/**
	 * Writes a record's columns in a SIDE TABLE, creating the row if it is not there.
	 *
	 * The same INSERT ... ON DUPLICATE KEY UPDATE that KenedoProperty::store() uses for an external
	 * property, and for the same reason: the side table's row is keyed on the record and holds
	 * nothing else that has to be filled in, so the write cannot fail for the want of one. An UPDATE
	 * would be the silent-failure shape - no row, no error, no value, and a reference gone.
	 *
	 * @param string $tableName
	 * @param string $keyColumn The column keying the side table to the record
	 * @param int    $id
	 * @param array  $updates column => value
	 * @return void
	 */
	protected static function upsertColumns($tableName, $keyColumn, $id, array $updates) {

		if (!$updates) {
			return;
		}

		$db = KenedoPlatform::getDb();

		$columns = array('`'.$keyColumn.'`');
		$values = array(':recordId');
		$sets = array();
		$params = array('recordId' => $id);

		foreach ($updates as $column => $value) {
			$columns[] = '`'.$column.'`';
			$values[] = ':val_'.$column;
			$sets[] = "`".$column."` = :val_".$column;
			$params['val_'.$column] = $value;
		}

		$db->setPreparedQuery(
			"INSERT INTO `".$tableName."` (".implode(', ', $columns).") VALUES (".implode(', ', $values).") "
			."ON DUPLICATE KEY UPDATE ".implode(', ', $sets),
			$params
		);

		$db->query();

	}

	/**
	 * @param string $tableName
	 * @param string $keyColumn
	 * @param int    $id
	 * @param array  $updates column => value
	 * @return void
	 */
	protected static function updateColumns($tableName, $keyColumn, $id, array $updates) {

		if (!$updates) {
			return;
		}

		$db = KenedoPlatform::getDb();

		$sets = array();
		$params = array('recordId' => $id);

		foreach ($updates as $column => $value) {
			$sets[] = "`".$column."` = :val_".$column;
			$params['val_'.$column] = $value;
		}

		$db->setPreparedQuery(
			"UPDATE `".$tableName."` SET ".implode(', ', $sets)." WHERE `".$keyColumn."` = :recordId",
			$params
		);

		$db->query();

	}

	// ---------------------------------------------------------------------------------------------
	// Exact mode - removing what the package does not contain
	// ---------------------------------------------------------------------------------------------

	/**
	 * Removes the target product's records that the package does not contain.
	 *
	 * DEEP TO SHALLOW, and that ordering is required rather than tidy: questions reference their page
	 * with a NO ACTION foreign key, so a page cannot go before its questions do. What hangs off the
	 * records through a list in their form (materials, media, detail panes) goes before all of them,
	 * because a materials row may name a question.
	 *
	 * What may and may not be removed has already been decided - ConfigboxProductTransferValidationHelper
	 * reports anything whose removal would take live cart data with it or be refused by a foreign key,
	 * and the operator has acknowledged it. Detection has to happen there, before anything is written,
	 * because after the first delete the report no longer describes the install.
	 *
	 * @param array $package
	 * @param int   $productId The product as it is here
	 * @param array $created   What pass one wrote, as [model => [sourceId => id here]]
	 * @return array What was removed, per kind
	 */
	protected static function pruneRecordsNotInPackage(array $package, $productId, array $created) {

		$pruned = array('answers' => array(), 'questions' => array(), 'pages' => array(), 'others' => array());

		self::pruneChildEntries($package['tree'], $created, $pruned['others']);

		// $created is keyed by the classes under the namespace. Asked through the names service, so that a name
		// from before means the same records: an empty list here would prune everything of the product.
		$keep = function($modelClass) use ($created) {
			return array_values($created[\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($modelClass)] ?? array());
		};

		// Answers first - they hang off questions.
		$pruned['answers'] = self::deleteRecordsNotIn(
			"SELECT a.`id` FROM `#__cbx_answers` a
				JOIN `#__cbx_questions` q ON a.`question_id` = q.`id`
				JOIN `#__cbx_pages` pg ON q.`page_id` = pg.`id`
				WHERE pg.`product_id` = :productId",
			array('productId' => $productId),
			$keep(\Rovexo\CbxCore\Catalog\Models\AnswersModel::class),
			'#__cbx_answers'
		);

		$pruned['questions'] = self::deleteRecordsNotIn(
			"SELECT q.`id` FROM `#__cbx_questions` q
				JOIN `#__cbx_pages` pg ON q.`page_id` = pg.`id`
				WHERE pg.`product_id` = :productId",
			array('productId' => $productId),
			$keep(\Rovexo\CbxCore\Catalog\Models\QuestionsModel::class),
			'#__cbx_questions'
		);

		$pruned['pages'] = self::deleteRecordsNotIn(
			"SELECT pg.`id` FROM `#__cbx_pages` pg WHERE pg.`product_id` = :productId",
			array('productId' => $productId),
			$keep(\Rovexo\CbxCore\Catalog\Models\PagesModel::class),
			'#__cbx_pages'
		);

		return $pruned;

	}

	/**
	 * Deletes calculations, and leaves those that something still uses.
	 *
	 * @param int[] $ids
	 * @return void
	 */
	protected static function deleteUnusedCalculations(array $ids) {

		$model = KenedoModel::getModel('ConfigboxModelCalculations');

		// Again as long as one goes: they can use each other
		do {

			$left = array();

			foreach ($ids as $id) {
				try {
					$model->delete(array((int) $id));
				}
				catch (KenedoValidationException $e) {
					$left[] = $id;
				}
			}

			$isProgress = (count($left) < count($ids));
			$ids = $left;

		} while ($isProgress && $ids);

	}

	/**
	 * Removes the records of a node's `childentries` lists that the package does not contain, deepest first.
	 *
	 * Only lists the package SAYS it carries (`childProperties`): one written before a list existed, or by a site
	 * without that customization, knows nothing about them, and silence is not "there are none".
	 *
	 * @param array $node
	 * @param array $created
	 * @param int[] $pruned Collected
	 * @return void
	 */
	protected static function pruneChildEntries(array $node, array $created, array &$pruned) {

		foreach ($node['childRecords'] ?? array() as $childNode) {
			self::pruneChildEntries($childNode, $created, $pruned);
		}

		foreach ($node['propertyChildEntries'] ?? array() as $entryNodes) {
			foreach ($entryNodes as $entryNode) {
				self::pruneChildEntries($entryNode, $created, $pruned);
			}
		}

		$model = KenedoModel::getModel($node['modelName']);
		$ownId = $created[$node['modelName']][(int) ($node['record'][$model->getTableKey()] ?? 0)] ?? NULL;

		if ($ownId === NULL) {
			return;
		}

		$properties = $model->getProperties();

		// The later list first: a materials row names its group, and the groups' list stands before the rows'
		foreach (array_reverse($node['childProperties'] ?? array()) as $propertyName) {

			$relation = isset($properties[$propertyName]) ? $properties[$propertyName]->getTransferChildRelation() : NULL;

			// Answers are counted and removed with the questions and pages, @see pruneRecordsNotInPackage
			if ($relation === NULL || \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore(KenedoModel::getModel($relation['model'])) === \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore(KenedoModel::getModel('ConfigboxModelAnswers'))) {
				continue;
			}

			$childModel = KenedoModel::getModel($relation['model']);
			$childModel->forgetRecords();
			$keepIds = array_values($created[\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($childModel)] ?? array());
			$childIds = array();

			foreach ($childModel->getRecords(array($childModel->getCollectionFilterName($relation['foreignKey']) => $ownId)) as $record) {
				$childIds[] = (int) $record->{$childModel->getTableKey()};
			}

			$gone = array_values(array_diff($childIds, $keepIds));

			if ($gone) {
				$childModel->delete($gone);
				$pruned = array_merge($pruned, $gone);
			}

		}

	}

	/**
	 * Deletes the rows the query finds whose ID is not in the keep list.
	 *
	 * @param string $selectSql
	 * @param array  $params
	 * @param int[]  $keepIds
	 * @param string $tableName
	 * @return int[] The IDs deleted
	 */
	protected static function deleteRecordsNotIn($selectSql, array $params, array $keepIds, $tableName) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery($selectSql, $params);

		$existingIds = array_map('intval', $db->loadResultList());
		$keepIds = array_map('intval', $keepIds);

		$toDelete = array_values(array_diff($existingIds, $keepIds));

		if (!$toDelete) {
			return array();
		}

		$db->setPreparedQuery(
			"DELETE FROM `".$tableName."` WHERE `id` IN (:ids)",
			array('ids' => $toDelete)
		);

		$db->query();

		return $toDelete;

	}

}
