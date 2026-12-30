<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Deleting a product and everything under it.
 * ===========================================
 *
 * A product is not one record - it is the product row, its configurator pages, their questions,
 * those questions' answers, its product detail panes and the calculations that belong to it. Until
 * now `ConfigboxModelProducts::canDelete()` simply refused as soon as it found any of that, and
 * emptying a real product by hand means hundreds of deletions in the right order. This helper does
 * that walk.
 *
 * WHAT IS UNDER A PRODUCT IS ASKED OF THE MODELS, not written down here. Each model already declares
 * what belongs to it - `getChildModel()` for its one child model, a `childentries` property for each
 * list it shows inside its own form - and that is the same declaration `copy()` recurses down and the
 * exporter carries. @see KenedoModel::getChildRelations, @see getLevels
 *
 * The two things that declaration cannot carry are declared here instead, in @see EXTRA_EDGES, and a
 * `childentries` whose records must NOT go with the product says so with one flag.
 * @see KenedoPropertyChildentries::$deleteWithParent
 *
 * THE ORDER IS THE DEEPEST LEVEL FIRST, and it is not a preference - the foreign keys are real. A
 * page's `product_id` REFERENCES the product with no ON DELETE clause, so the product row cannot go
 * while a page still names it; the same holds for questions under pages and answers under
 * questions. So the cascade works from the bottom up, exactly as @see KenedoModel::copy works from
 * the top down, and for the mirror-image reason - the walk is the same walk, read backwards.
 *
 * WHAT MAKES IT SAFE - THE DELETION SCOPE
 *
 * Every canDelete() in the product graph refuses a record something still points at, which is right
 * for a single delete and useless for a cascade: a page always has questions, a question always has
 * answers, and the product's own rules always name its own answers. The cascade therefore declares
 * its whole plan first (@see KenedoModel::beginDeletionScope) and every one of those checks then
 * asks of each blocker it finds whether that blocker is in the plan too.
 *
 * The distinction that buys is the one that matters here: a reference from INSIDE the plan is not a
 * reason to stop, because the referring record is going as well - but a reference from OUTSIDE it
 * still refuses, with its original message. That is what stops a delete from taking down something
 * shared. In practice only calculations can be shared at all (pages, questions, answers and detail
 * panes each belong to exactly one product), and a calculation reached from another product's
 * question, answer or matrix is refused by the checks that already existed. The one kind of
 * reference none of them sees is a `Calculation()` term inside another product's formula, which is
 * why this helper checks for that itself. @see getSharedCalculationBlockers
 *
 * WHAT IS NOT DELETED, deliberately:
 *
 *   - Calculations with no product (`product_id` IS NULL). Those are the shared ones - most
 *     calculations predate the column being recorded at all - and nothing says they were this
 *     product's.
 *   - Orders and quotes. Their lines keep the product id as plain data; the tables have no foreign
 *     key to the product because an order is frozen at checkout and must stay readable afterwards.
 *   - Product lists, tax classes, customer groups. The product's membership row in a list goes
 *     (`ConfigboxModelProducts::afterDelete`), the list does not.
 *
 * Live cart positions DO go, by an ON DELETE CASCADE that was always there: a cart holding a
 * product that no longer exists cannot be priced.
 *
 * @see ConfigboxControllerAdminproducts::deleteCascade for the admin-facing task
 * @see ConfigboxProductTransferHelper which walks the same graph in order to export it
 */
class ConfigboxProductDeleteHelper {

	/**
	 * The levels a product cascade cannot learn from the metadata, by the model they hang off.
	 *
	 * EVERYTHING ELSE IS DERIVED. Pages, questions, answers and detail panes are declared by the
	 * models themselves - `getChildModel()` for the first two, a `childentries` property for the
	 * others - and @see getLevels reads them there. These two are declared nowhere, because neither
	 * is a list a record shows inside its parent's form:
	 *
	 *  - **The product's OWN calculations.** `product_id` names the owner, so one belonging to another
	 *    product - or to none - is never in the plan. See the class comment.
	 *  - **Example configurations.** Nothing else would remove them: `product_id` is NOT NULL and
	 *    carries no foreign key, so a product deleted without them leaves rows naming a product that
	 *    no longer exists. An example belongs to exactly one product, so there is no sharing question.
	 *
	 * The obvious way to derive these too would be to give the products model a `childentries` for
	 * each. It is the wrong way: that property type RENDERS A LIST VIEW INTO THE EDIT FORM, so
	 * declaring one to satisfy a deletion walk would put two new tabs on the product form. A
	 * declaration whose only reader is the cascade belongs here, where it says so.
	 *
	 * `'first' => true` IS A FOREIGN KEY SPEAKING, not a preference. Every key into
	 * `cbx_questions` from the calculation tables is NO ACTION - three columns on
	 * `calculation_matrices` (multiquestionid, column_question_id, row_question_id) and four on
	 * `calculation_codes` (question_id_a..question_id_d). While calculations went last, a product
	 * priced by a lookup table could not be deleted at all: the questions level died on MySQL errno
	 * 1451 and surfaced as 409 RECORD_IN_USE, with the preview reporting nothing in the way. Deleting
	 * calculations first takes their matrix, code and formula rows with them (ON DELETE CASCADE on the
	 * shared primary key), which frees the questions; the questions and answers naming a calculation
	 * back are nulled by SET NULL keys on rows this same cascade is about to remove anyway.
	 *
	 * Examples carry no such flag and want none: their `product_id` has no foreign key at all, so
	 * nothing constrains where they sit. They go with the rest, after what the models declare - which
	 * is also where the hand-written table this replaced had them, and what the API contract prints.
	 *
	 * @see getLevels which splices these into the derived walk
	 * @see getRelations which is where 'first' becomes true of the emitted ORDER rather than only of
	 *   this array
	 */
	const EXTRA_EDGES = array(
		\Rovexo\CbxCore\Catalog\Models\ProductsModel::class => array(
			array('model' => \Rovexo\CbxCore\Configurator\Models\CalculationsModel::class, 'foreignKey' => 'product_id', 'first' => true),
			array('model' => \Rovexo\CbxCore\Catalog\Models\ExamplesModel::class,     'foreignKey' => 'product_id'),
		),
	);

	/**
	 * The name each stock level reports under in the payload - what the confirmation dialog, the
	 * `cbx_delete_product_deep` tool and the specs read.
	 *
	 * PUBLISHED NAMES, so they are written down rather than derived. A key computed from the model
	 * class would give `productDetailPanes` where every caller says `detailPanes`, and that line
	 * would silently vanish from the dialog. A model NOT listed here - one a customization brought
	 * into the graph - gets a key derived from its class name, which is nobody's published contract
	 * and only has to be stable within a request.
	 */
	const LEVEL_KEYS = array(
		\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class       => 'calculations',
		\Rovexo\CbxCore\Catalog\Models\AnswersModel::class            => 'answers',
		\Rovexo\CbxCore\Catalog\Models\QuestionsModel::class          => 'questions',
		\Rovexo\CbxCore\Catalog\Models\PagesModel::class              => 'pages',
		\Rovexo\CbxCore\Catalog\Models\ProductDetailPanesModel::class => 'detailPanes',
		\Rovexo\CbxCore\Catalog\Models\ProductMediaModel::class       => 'media',
		\Rovexo\CbxCore\Catalog\Models\ExamplesModel::class           => 'examples',
		\Rovexo\CbxCore\Catalog\Models\ProductsModel::class           => 'products',
	);

	/** @var array|null Memo for getLevels() - the graph cannot change within a request. */
	protected static $memoLevels = NULL;

	/**
	 * Every level of a product cascade, DEEPEST FIRST - this array is the deletion order, and each
	 * row says everything about its level: the payload name it reports under, what to call it in
	 * front of an operator, and the parent edges it is collected from.
	 *
	 * READ OFF THE MODELS, NOT WRITTEN DOWN. This used to be a hand-kept table of seven models,
	 * their parents and their foreign keys - a second description of a graph the models already
	 * describe to `copy()` and to the exporter, kept in step by hand, and one that could not know
	 * about anything a customization added: those rows stayed behind, or the delete failed on their
	 * foreign key. Now it is a walk over @see KenedoModel::getChildRelations, so a customization that
	 * gives a product a child list is in the cascade the moment it exists - and a `childentries`
	 * whose records should NOT go with the product is one flag away.
	 * @see KenedoPropertyChildentries::$deleteWithParent
	 *
	 * THE ORDER IS A POST-ORDER WALK, which is what makes it a deletion order at all: a model is
	 * emitted only after everything hanging off it. That is not a preference - answers, questions and
	 * pages have real foreign keys with no ON DELETE clause, so a parent cannot go while a child
	 * still names it. Siblings keep the order they are handed over in, which is how calculations come
	 * FIRST: @see EXTRA_EDGES marks them `'first' => true` and @see getRelations puts those ahead of
	 * what the model declares, so the matrix and code rows naming this product's questions are gone
	 * before the questions level runs.
	 *
	 * THE INVARIANT ANY REORDER MUST KEEP: every level's parent appears LATER in the result than the
	 * level itself. @see getPlan walks this in reverse and reads $plan[parent], so breaking it is an
	 * undefined index - a warning and an empty child list, i.e. a silently incomplete plan rather than
	 * an error. The post-order walk cannot break it; a hand-edit of EXTRA_EDGES could.
	 *
	 * WHAT NO ORDER CAN SOLVE, AND WHAT DOES: a matrix naming another calculation of the SAME product
	 * (column_calc_id, row_calc_id, calcmodel_id_multi, all NO ACTION) sits in the same level, and no
	 * arrangement of levels separates them - `KenedoModel::delete()` walks a level's ids one row at a
	 * time and InnoDB checks foreign keys per row, so whichever calculation goes first while the
	 * other's matrix still names it takes a 1451, and a mutual pair could not be ordered at all. That
	 * needs INTRA-level ordering, which a list of levels cannot express whether it is hand-written or
	 * derived; it is done instead by emptying the whole level's type subtables before the level runs.
	 * @see deleteProducts
	 *
	 * For the stock graph this produces calculations, answers, questions, pages, detail panes,
	 * examples, products - and a spec pins that.
	 *
	 * @return array[] [modelClass => ['key'=>string, 'label'=>string, 'edges'=>[['parent'=>string, 'foreignKey'=>string], …]]]
	 *   deepest level first, the root last and with no edges.
	 * @throws KenedoSystemException if the composition graph loops back on itself
	 * @see getPlan which walks this in reverse to collect, then reports in this order to delete
	 */
	public static function getLevels() {

		if (self::$memoLevels === NULL) {
			$levels = array();
			self::collectLevels(\Rovexo\CbxCore\Catalog\Models\ProductsModel::class, array(), $levels);
			self::$memoLevels = $levels;
		}

		return self::$memoLevels;

	}

	/**
	 * One step of the post-order walk: emit everything below $modelClass, then $modelClass itself.
	 *
	 * A model already emitted is not emitted again - only the new parent edge is recorded, so a model
	 * reachable from two places is collected from both and still deleted before either of them. What
	 * cannot be tolerated is a LOOP: the graph would have no deletion order at all, and the walk no
	 * end. The trail is the path currently being walked, so it catches one without forbidding the
	 * diamond.
	 *
	 * @param string   $modelClass
	 * @param string[] $trail  The models between the root and this one, exclusive
	 * @param array    $levels Accumulator, in emission order
	 * @return void
	 * @throws KenedoSystemException if $modelClass is already on the trail
	 */
	protected static function collectLevels($modelClass, array $trail, array &$levels) {

		if (in_array($modelClass, $trail, true)) {
			$loop = array_merge($trail, array($modelClass));
			throw KenedoSystemException::logged('The product composition graph loops: '.implode(' -> ', $loop).'. A model cannot be a descendant of itself - check getChildModel() and the childentries properties along that path.');
		}

		// Emitted already, on another path. Its own children went before it then, and the edge the
		// caller is about to record does not change that.
		if (isset($levels[$modelClass])) {
			return;
		}

		$trail[] = $modelClass;

		foreach (self::getRelations($modelClass) as $relation) {

			$childClass = $relation['model'];

			self::collectLevels($childClass, $trail, $levels);

			$levels[$childClass]['edges'][] = array(
				'parent'     => $modelClass,
				'foreignKey' => $relation['foreignKey'],
			);

			// First label wins - a level reached from two parents is one kind of record, and the
			// first name for it is as good as the second.
			if ($levels[$childClass]['label'] === '' && !empty($relation['label'])) {
				$levels[$childClass]['label'] = $relation['label'];
			}

		}

		$levels[$modelClass] = array(
			'key'   => self::getLevelKey($modelClass),
			'label' => '',
			'edges' => array(),
		);

	}

	/**
	 * What hangs off $modelClass, in the order the walk should take it: the extra edges that asked to
	 * go first, then what the model declares, then the rest of the extra edges.
	 *
	 * THE POSITION IS LOAD-BEARING, not tidiness. A post-order walk emits siblings in the order it
	 * receives them, so this method is where `'first' => true` stops being a word in an array and
	 * becomes calculations preceding the questions whose ids their matrix and code rows carry - the
	 * whole reason a product priced by a lookup table can be deleted at all. @see EXTRA_EDGES
	 *
	 * @param string $modelClass
	 * @return array[] [['model'=>string, 'foreignKey'=>string, 'label'=>string], …]
	 * @see KenedoModel::getChildRelations
	 */
	protected static function getRelations($modelClass) {

		$first = array();
		$rest = array();

		foreach (self::EXTRA_EDGES[$modelClass] ?? array() as $edge) {
			$relation = $edge + array('label' => '', 'source' => 'declared');
			if (!empty($edge['first'])) {
				$first[] = $relation;
			}
			else {
				$rest[] = $relation;
			}
		}

		return array_merge($first, KenedoModel::getModel($modelClass)->getChildRelations(), $rest);

	}

	/**
	 * The payload name for a level: the published one where there is one, else derived.
	 *
	 * @param string $modelClass
	 * @return string
	 * @see LEVEL_KEYS
	 */
	protected static function getLevelKey($modelClass) {

		// The levels are keyed by the classes under the namespace; a name from before means the same level
		$modelClass = \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore((string) $modelClass);

		if (isset(self::LEVEL_KEYS[$modelClass])) {
			return self::LEVEL_KEYS[$modelClass];
		}

		$position = strpos($modelClass, 'Model');

		return lcfirst($position === false ? $modelClass : \Rovexo\CbxCore\Framework\Mvc\ClassNames::nameOf($modelClass, 'Model'));

	}

	// ---------------------------------------------------------------------------------------------
	// The plan
	// ---------------------------------------------------------------------------------------------

	/**
	 * Works out every record the given products' deletion would remove.
	 *
	 * Built through the models rather than by querying the tables: `getRecords()` with the child
	 * property's own filter name is the same route `KenedoModel::getExportData()` takes, so a
	 * customization that changed what a filter means is honoured here as well.
	 *
	 * COLLECTED ROOT-FIRST, REPORTED DEEPEST-FIRST. A level can only be collected once its parents'
	 * ids are known, which is the reverse of the order it must be deleted in - hence one walk of the
	 * level list between two array_reverse calls.
	 *
	 * @param int[] $productIds
	 * @return array [modelClass => int[]], in getLevels() order, deepest level first
	 * @throws KenedoNotFoundException if a product does not exist
	 */
	public static function getPlan(array $productIds) {

		$productIds = self::assertProductsExist($productIds);

		$plan = array();

		foreach (array_reverse(self::getLevels(), true) as $modelClass => $level) {

			// The root, and the only level whose ids the caller supplies. It has no edges because
			// nothing in the graph is above it.
			if (!$level['edges']) {
				$plan[$modelClass] = $productIds;
				continue;
			}

			// Reversing the deletion order puts every parent before its children, so each edge's
			// parent ids are already known. A level reached from two parents is the union of both -
			// which is why this collects into one array rather than assigning.
			$ids = array();

			foreach ($level['edges'] as $edge) {
				foreach (self::getChildIds($modelClass, $edge['foreignKey'], $plan[$edge['parent']]) as $id) {
					$ids[] = $id;
				}
			}

			$plan[$modelClass] = array_values(array_unique($ids));

		}

		return array_reverse($plan, true);

	}

	/**
	 * Normalises the requested ids and refuses any that names no product.
	 *
	 * One query for the batch: this only has to know WHETHER each row exists, and `getRecord()` would
	 * build a fully hydrated product - every property and its translations - to answer that.
	 *
	 * @param int[] $productIds
	 * @return int[] The ids, de-duplicated and integer-cast
	 * @throws KenedoNotFoundException naming the first id that does not exist
	 */
	protected static function assertProductsExist(array $productIds) {

		$productIds = array_values(array_unique(array_map('intval', $productIds)));

		if (!$productIds) {
			return $productIds;
		}

		$model = KenedoModel::getModel('ConfigboxModelProducts');
		$key = $model->getTableKey();

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery('SELECT `'.$key.'` FROM `'.$model->getTableName().'` WHERE `'.$key.'` IN (:ids)', array('ids' => $productIds));
		$existing = array_flip(array_map('intval', $db->loadResultList()));

		foreach ($productIds as $productId) {
			if (!isset($existing[$productId])) {
				throw new KenedoNotFoundException(KText::sprintf('There is no product with ID %s to delete.', $productId));
			}
		}

		return $productIds;

	}

	/**
	 * The plan as the confirmation dialog needs it: what is going, how much of it, and anything
	 * that would stop it.
	 *
	 * The blocker list is gathered BEFORE the operator is asked to confirm rather than after. Being
	 * told to type a confirmation and only then learning it was never going to work is a poor way to
	 * find out - and it is not merely a courtesy, because a refusal that arrives mid-cascade cannot
	 * be undone completely. @see getBlockers
	 *
	 * @param int[] $productIds
	 * @return array{products:array, counts:array, blockers:string[]}
	 * @throws KenedoNotFoundException if a product does not exist
	 */
	public static function describePlan(array $productIds) {

		$plan = self::getPlan($productIds);

		$products = array();

		foreach ($plan[\Rovexo\CbxCore\Catalog\Models\ProductsModel::class] as $productId) {
			$products[] = array(
				'id'    => $productId,
				'title' => ConfigboxCacheHelper::getTranslation('#__cbx_strings', 1, $productId),
			);
		}

		$counts = array();

		foreach (self::getLevels() as $modelClass => $level) {
			// The root is the product itself, which the operator picked and does not need counting back
			// to them - and it is the one level with no edges. `counts` is "what goes WITH it".
			if ($level['edges']) {
				$counts[$level['key']] = count($plan[$modelClass]);
			}
		}

		// Uploaded images and files, asked of the properties that own them without removing anything.
		// Worth naming separately in the dialog: rows can be restored from a database backup, an
		// uploaded image cannot.
		$counts['files'] = count(self::getFilePaths($plan));

		return array(
			'products' => $products,
			'counts'   => $counts,
			'blockers' => self::getBlockers($plan),
		);

	}

	/**
	 * Every file the plan would remove from disk, asked of the properties that own them and
	 * removing nothing.
	 *
	 * @param array $plan As returned by getPlan()
	 * @return string[]
	 * @see KenedoModel::getDeletionFilePaths
	 */
	protected static function getFilePaths(array $plan) {

		$paths = array();

		foreach (array_keys(self::getLevels()) as $modelClass) {

			if (!$plan[$modelClass]) {
				continue;
			}

			$model = KenedoModel::getModel($modelClass);

			$paths = array_merge($paths, $model->getDeletionFilePaths($plan[$modelClass]));

		}

		return array_values(array_unique($paths));

	}

	/**
	 * Everything that would stop this plan, asked with the scope active so only references from
	 * OUTSIDE the plan count.
	 *
	 * TWO SOURCES, and neither is redundant. `canDelete()` on every planned record is what the delete
	 * itself will ask; the formula scan finds the one reference `canDelete()` structurally cannot see.
	 *
	 * WHY IT STILL RUNS BEFORE THE TRANSACTION. It no longer has to for safety's sake: files are
	 * reported by their properties and removed only once the outermost transaction commits
	 * (@see KenedoProperty::getDeletionFilePaths), so a refusal partway down the cascade really does leave
	 * everything as it was, on disk as well as in the tables. What it buys is the ANSWER: the
	 * operator is told what is in the way before being asked to type a confirmation, rather than
	 * after. The preview and the delete call the same method, so the two cannot disagree.
	 *
	 * COST: one canDelete() per planned record, and a decode of every formula calculation on the
	 * install. On a large product that is a few hundred queries, paid on each dialog open. It is an
	 * admin action on a handful of products, and the alternative is a confirmation dialog that
	 * promises something it has not checked.
	 *
	 * @param array $plan As returned by getPlan()
	 * @return string[] One sentence per reason, empty when there is none
	 */
	protected static function getBlockers(array $plan) {

		$blockers = array();

		// This method always owns the scope it needs. It used to conditionally adopt a caller's, which
		// meant a flag and a public isDeletionScopeActive() to read; two sequential non-overlapping
		// scopes are what beginDeletionScope() is for, and they need neither.
		KenedoModel::beginDeletionScope(self::getScope($plan));

		try {

			foreach (array_keys(self::getLevels()) as $modelClass) {

				$model = KenedoModel::getModel($modelClass);

				foreach ($plan[$modelClass] as $id) {
					try {
						$model->canDelete($id);
					}
					catch (KenedoValidationException $e) {
						// Every reason, not just the first - the operator has to clear all of them before
						// the delete can go through, and one round trip per reason is no way to learn that.
						$blockers = array_merge($blockers, $e->getMessages());
					}
				}

			}

			$blockers = array_merge($blockers, self::getSharedCalculationBlockers($plan));

		}
		finally {
			KenedoModel::endDeletionScope();
		}

		return array_values(array_unique($blockers));

	}

	// ---------------------------------------------------------------------------------------------
	// Collecting a level
	// ---------------------------------------------------------------------------------------------

	/**
	 * IDs of the records of $modelClass whose $foreignKeyProperty points at one of $parentIds.
	 *
	 * ONE query per level. A Kenedo filter value may be an ARRAY - `KenedoProperty::getWheres()` turns
	 * it into an `IN (...)`, and all six foreign keys the cascade walks are join properties, which
	 * inherit that. This used to run one `getRecords()` per parent id, on the belief that a scalar was
	 * the only shape every property accepts; it is not, and the loop cost a query per page and per
	 * question - 244 of them on a 40-page product where 6 will do.
	 *
	 * Still through the model rather than a bare SELECT, so a customization that redefined what the
	 * filter means is honoured - the same reason `KenedoModel::getExportData()` collects this way.
	 *
	 * THE FILTER KEY COMES FROM THE MODEL, not from the property's `getFilterName()`. That method
	 * answers '' for a foreign key whose list offers no filter CONTROL - a presentation decision - and
	 * this used to refuse on it, on the reading that an un-filterable key cannot be collected by.
	 * It can: `getWheres()` matches on the column reference whatever the property declares. The
	 * refusal was the right instinct (answering "no children" would orphan the rows) aimed at the
	 * wrong fact, and it cost three weeks of every product in the store being undeletable - one child
	 * list of ours declared no filter control, and the Remove button answered 500 for every product
	 * on the site. @see KenedoModel::getCollectionFilterName
	 *
	 * @param string $modelClass
	 * @param string $foreignKeyProperty
	 * @param int[]  $parentIds
	 * @return int[]
	 * @throws KenedoSystemException if the child model has no such property - the one case where
	 *         there is genuinely nothing to collect by
	 */
	protected static function getChildIds($modelClass, $foreignKeyProperty, array $parentIds) {

		if (!$parentIds) {
			return array();
		}

		$model = KenedoModel::getModel($modelClass);

		$filterName = $model->getCollectionFilterName($foreignKeyProperty);

		$key = $model->getTableKey();
		$ids = array();

		foreach ($model->getRecords(array($filterName => $parentIds)) as $record) {
			$ids[] = (int)$record->{$key};
		}

		return array_values(array_unique($ids));

	}

	/**
	 * Turns a list of reasons into one refusal carrying all of them, or does nothing when empty.
	 *
	 * @param string[] $blockers
	 * @return void
	 * @throws KenedoValidationException if there is at least one reason
	 */
	protected static function refuseIfAny(array $blockers) {

		if (!$blockers) {
			return;
		}

		$failure = new KenedoValidationException(array_shift($blockers));

		foreach ($blockers as $blocker) {
			$failure->absorb(new KenedoValidationException($blocker));
		}

		throw $failure;

	}

	/**
	 * Reports any planned calculation that a formula OUTSIDE the plan still refers to.
	 *
	 * This exists because it is the one reference the existing checks cannot see. A calculation used
	 * by another product's question, answer or matrix is caught by
	 * `ConfigboxModelCalculations::canDelete()` through `getRecordUsage()`, which reads
	 * `getRecordUsageInfo()` - a map of foreign key COLUMNS. A `Calculation()` term inside a formula
	 * is not a column; it is a node in the formula's JSON, and nothing in that map can find it.
	 *
	 * Returned rather than thrown, because the dialog wants to show these before asking for a
	 * confirmation. The delete calls this too and refuses on it, so nothing depends on the dialog
	 * having asked.
	 *
	 * @param array $plan As returned by getPlan()
	 * @return string[] One sentence per blocking formula, empty when there is none
	 */
	protected static function getSharedCalculationBlockers(array $plan) {

		$calculationIds = $plan[\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class];

		if (!$calculationIds) {
			return array();
		}

		$planned = array_flip($calculationIds);

		// ONE query for every formula on the install and its name, rather than a getRecords() over the
		// calculations plus a getCalculationJson() per formula - which on a store with a few hundred
		// formulas was a few hundred round trips, paid on every dialog open. A formula and its
		// calculation share a primary key, so this is a plain join.
		$db = KenedoPlatform::getDb();
		$db->setQuery("
		SELECT `f`.`id`, `f`.`calc`, `c`.`name`
		FROM `#__cbx_calculation_formulas` AS `f`
		INNER JOIN `#__cbx_calculations` AS `c` ON `c`.`id` = `f`.`id`");
		$formulas = $db->loadObjectList();

		$blockers = array();

		foreach ($formulas as $formula) {

			// A formula going away with the product cannot block it.
			if (isset($planned[(int)$formula->id])) {
				continue;
			}

			foreach (ConfigboxProductTransferHelper::findCalculationIdsInFormula($formula->calc) as $referencedId) {

				if (!isset($planned[$referencedId])) {
					continue;
				}

				// No brackets or colons in a translatable source string - it doubles as the key of an
				// ini entry, and parse_ini_file will not have them.
				$blockers[] = KText::sprintf(
					'Cannot delete calculation %s, ID %s, because the formula of calculation %s, ID %s, uses it. That calculation belongs to another product - change its formula first.',
					self::getCalculationName(KenedoModel::getModel('ConfigboxModelCalculations'), $referencedId),
					$referencedId,
					$formula->name,
					$formula->id
				);

			}

		}

		return $blockers;

	}

	/**
	 * @param KenedoModel $calculationModel
	 * @param int         $calculationId
	 * @return string
	 */
	protected static function getCalculationName($calculationModel, $calculationId) {

		$record = $calculationModel->getRecord($calculationId);

		return $record ? $record->name : (string)$calculationId;

	}

	// ---------------------------------------------------------------------------------------------
	// The delete
	// ---------------------------------------------------------------------------------------------

	/**
	 * Deletes the given products and everything under them, or nothing at all.
	 *
	 * ONE TRANSACTION AROUND THE WHOLE CASCADE. Each `KenedoModel::delete()` inside it opens its own
	 * - `KenedoDatabase` nests those as savepoints - so a level that refuses unwinds to the state
	 * before that level, and this method's rollback then unwinds the rest. A half-deleted product is
	 * the one outcome that must not be possible: it has no admin screen that can finish the job.
	 *
	 * FILES ARE COVERED TOO, which they were not when this was first written. A file or image
	 * property no longer unlinks during its own delete: it reports its paths, `KenedoModel::delete()`
	 * queues them, and `KenedoDatabase` removes them only when the OUTERMOST transaction commits -
	 * which for a cascade is this method's commit, not the per-level ones. So a rollback here really
	 * does leave the catalogue as it was, on disk as much as in the tables.
	 * @see KenedoProperty::getDeletionFilePaths, @see KenedoDatabase::deferUntilCommit
	 *
	 * @param int[] $productIds
	 * @return array{deleted:array<string,int>, products:int[]} How many of each entity went
	 * @throws KenedoValidationException if something outside the products still needs a record
	 * @throws KenedoNotFoundException if a product does not exist
	 * @throws KenedoSystemException if the delete fails for a reason the caller cannot act on
	 */
	public static function deleteProducts(array $productIds) {

		$plan = self::getPlan($productIds);

		// The ONE check the per-level deletes cannot make for themselves: a formula term naming a
		// planned calculation is a node in JSON, not a foreign key, so no canDelete() can see it.
		// Everything else is left to KenedoModel::delete(), which already checks canDelete() for
		// every id of a level before deleting any of it. Running the full getBlockers() here as well
		// asked those same expensive questions a second time in the same request, and the preview
		// has already shown the operator the complete list.
		self::refuseIfAny(self::getSharedCalculationBlockers($plan));

		$db = KenedoPlatform::getDb();

		// Declared before the transaction is opened, so a scope that cannot be established (one is
		// somehow already active) leaves no transaction hanging. It has to be ended whatever happens
		// after that, including on a refusal - one left standing would make every later delete in
		// the same request skip checks it must honour, which is why endDeletionScope() is in a
		// finally rather than at the end of the happy path.
		KenedoModel::beginDeletionScope(self::getScope($plan));

		$transactionOpen = false;

		try {

			$db->startTransaction();
			$transactionOpen = true;

			// THE ONE PIECE OF ORDERING THAT HAPPENS INSIDE A LEVEL RATHER THAN BETWEEN LEVELS, and the
			// reason it cannot be a level of its own: a calculation and its matrix row are one record in
			// two tables, so a matrix has no independent existence to schedule - it is simply the half of
			// the calculation that holds the outbound references. Emptying that half for the WHOLE level
			// up front is what lets the calculation rows go in any order, which matters because within one
			// level there is no order that works: `column_calc_id` and friends are NO ACTION, InnoDB checks
			// per row, and two calculations whose matrices read each other cannot be sequenced at all.
			//
			// It is inside the transaction, so a refusal further down puts these rows back with the rest.
			// After the blocker check above and before any canDelete(), which is what keeps the EXTERNAL
			// case refusing: a matrix belonging to another product's calculation is untouched here, so
			// ConfigboxModelCalculations::canDelete() still finds it through getRecordUsage() and the
			// whole cascade refuses rather than removing a calculation somebody else reads. That check
			// reads the tables directly, so rows deleted here are already invisible to it.
			KenedoModel::getModel('ConfigboxModelCalculations')->deleteTypeRows($plan[\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class]);

			// The materials rows read the product's questions and calculations, so they go before those.
			// They would go with the product anyway (ON DELETE CASCADE), only too late.
			$db->setPreparedQuery("DELETE FROM `#__cbx_bom_items` WHERE `product_id` IN (:ids)", array('ids' => $plan[\Rovexo\CbxCore\Catalog\Models\ProductsModel::class]));
			$db->query();

			$deleted = array();

			foreach (self::getLevels() as $modelClass => $level) {

				$ids = $plan[$modelClass];

				if (!$ids) {
					$deleted[$level['key']] = 0;
					continue;
				}

				KenedoModel::getModel($modelClass)->delete($ids);

				$deleted[$level['key']] = count($ids);

			}

			$db->commitTransaction();
			$transactionOpen = false;

		}
		catch (Throwable $e) {

			// Only if one was actually opened - a throw between beginDeletionScope() and
			// startTransaction() would otherwise pop a savepoint this method never pushed, which
			// does not fail here but in whatever writes next.
			if ($transactionOpen) {
				$db->rollbackTransaction();
			}

			if ($e instanceof KenedoException) {
				$e->addContext('cascading delete of product '.implode(', ', $plan[\Rovexo\CbxCore\Catalog\Models\ProductsModel::class]));
			}

			if ($e instanceof KenedoValidationException || $e instanceof KenedoSystemException) {
				throw $e;
			}

			throw KenedoSystemException::fromException($e, 'Cascading delete of products '.implode(', ', $plan[\Rovexo\CbxCore\Catalog\Models\ProductsModel::class]));

		}
		finally {
			KenedoModel::endDeletionScope();
		}

		// What was made from the tables the deletion changed goes; entries of other tables (orders, settings,
		// customers) stay. The transaction has ended, so the cache is told once more by the database class too.
		ConfigboxCacheHelper::purgeCacheAfterChanges();

		foreach (array_keys(self::getLevels()) as $modelClass) {
			KenedoModel::getModel($modelClass)->forgetRecords();
		}

		return array(
			'deleted'  => $deleted,
			'products' => $plan[\Rovexo\CbxCore\Catalog\Models\ProductsModel::class],
		);

	}

	/**
	 * Turns a plan into what `KenedoModel::beginDeletionScope()` wants: the same IDs, plus the
	 * calculation IDs repeated under the type-specific calculation models.
	 *
	 * The repeat is not padding. A matrix, a formula and a code row each carry their calculation's OWN
	 * id as primary key - they are one record split across two tables - and
	 * `ConfigboxModelCalculations::getRecordUsageInfo()` reports matrix usages against that id. Without
	 * naming those models the scope, a matrix belonging to a calculation in the plan would be read as
	 * an outside reference and refuse.
	 *
	 * The list of them comes from the calculations model, which already owns it: it maps each
	 * calculation type to its model and its afterDelete() is what removes those rows. Restating the
	 * three class names here would be a third copy of the same fact.
	 *
	 * @param array $plan As returned by getPlan()
	 * @return array [modelName => int[]]
	 * @see ConfigboxModelCalculations::getTypeModelClasses
	 */
	protected static function getScope(array $plan) {

		$scope = $plan;

		$calculationIds = $plan[\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class];

		if ($calculationIds) {
			$calculationModel = KenedoModel::getModel('ConfigboxModelCalculations');
			foreach ($calculationModel->getTypeModelClasses() as $modelClass) {
				$scope[$modelClass] = $calculationIds;
			}
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_bom_items` WHERE `product_id` IN (:ids)", array('ids' => $plan[\Rovexo\CbxCore\Catalog\Models\ProductsModel::class]));
		$scope[\Rovexo\CbxCore\Catalog\Models\BomItemsModel::class] = array_map('intval', (array) $db->loadResultList());

		return $scope;

	}

}
