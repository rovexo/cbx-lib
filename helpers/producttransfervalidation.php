<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What is checked before a product import writes anything.
 * ========================================================
 *
 * Everything here runs against an untouched install and reports; nothing here changes anything.
 * That is the point - the operator has to be able to see what an import would do while it is still
 * true, and after the first write the report no longer describes the install.
 *
 * FINDINGS COME IN THREE STRENGTHS, and they are kept apart because the operator's move differs:
 *
 *   BLOCKER  the import cannot proceed. A package this build cannot read; a required reference with
 *            nothing to point at; a record that must be removed but whose removal the database will
 *            refuse. Nothing the operator ticks makes these safe.
 *
 *   WARNING  the import can proceed, and the operator decides. A CBX version that does not match; a
 *            customer group the target does not have; questions whose removal will take live cart
 *            rows with them. These are acknowledged explicitly, one decision per kind of risk.
 *
 *   NOTICE   worth saying, needs no decision. What will be created, what will be replaced.
 *
 * THE VERSION CHECK covers the customization layer as well as the core, and both come from
 * #__cbx_system_vars rather than from the component's file version - a package cares about the
 * shape of the tables it is going into, and an install with a customization layer has columns and
 * models the exporting install may not have had. A mismatch is a WARNING, never a blocker: the two
 * numbers differing does not mean the package will not fit, only that nobody has promised it will.
 *
 * @see ConfigboxProductTransferHelper for the package format
 * @see ConfigboxProductTransferImportHelper which consumes the resolved references this produces
 */
class ConfigboxProductTransferValidationHelper {

	const LEVEL_BLOCKER = 'blocker';
	const LEVEL_WARNING = 'warning';
	const LEVEL_NOTICE  = 'notice';

	/**
	 * Kinds of warning, so the UI can ask for one acknowledgement per kind rather than one per row.
	 */
	const KIND_VERSION        = 'version';
	const KIND_MISSING_REF    = 'missing_reference';
	const KIND_CART_DATA_LOSS = 'cart_data_loss';
	const KIND_OVERWRITE      = 'overwrite';
	const KIND_ID_CONFLICT    = 'id_conflict';
	const KIND_LANGUAGE       = 'language';

	/**
	 * The record classes an exact-ID import writes under the package's own IDs, and how to ask this
	 * install who owns a given ID.
	 *
	 * Each query takes an `:productId` and an ID list, and returns the rows whose ID the package wants
	 * but which belong to something ELSE - a page of another product, a question on another product's
	 * page, a calculation of another product. `owner` is that other product, for the message.
	 *
	 * @see checkIdOwnership
	 */
	protected static function getOwnershipQueries() {

		return array(
			\Rovexo\CbxCore\Catalog\Models\PagesModel::class => array(
				'label' => 'page',
				'query' => "SELECT pg.`id`, pg.`product_id` AS owner FROM `#__cbx_pages` pg
								WHERE pg.`id` IN (%s) AND pg.`product_id` <> :productId",
			),
			\Rovexo\CbxCore\Catalog\Models\QuestionsModel::class => array(
				'label' => 'question',
				'query' => "SELECT q.`id`, pg.`product_id` AS owner FROM `#__cbx_questions` q
								JOIN `#__cbx_pages` pg ON q.`page_id` = pg.`id`
								WHERE q.`id` IN (%s) AND pg.`product_id` <> :productId",
			),
			\Rovexo\CbxCore\Catalog\Models\AnswersModel::class => array(
				'label' => 'answer',
				'query' => "SELECT a.`id`, pg.`product_id` AS owner FROM `#__cbx_answers` a
								JOIN `#__cbx_questions` q ON a.`question_id` = q.`id`
								JOIN `#__cbx_pages` pg ON q.`page_id` = pg.`id`
								WHERE a.`id` IN (%s) AND pg.`product_id` <> :productId",
			),
			\Rovexo\CbxCore\Catalog\Models\ProductDetailPanesModel::class => array(
				'label' => 'detail pane',
				'query' => "SELECT d.`id`, d.`product_id` AS owner FROM `#__cbx_product_detail_panes` d
								WHERE d.`id` IN (%s) AND d.`product_id` <> :productId",
			),
			\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class => array(
				'label' => 'calculation',
				// A calculation's product_id is nullable, and a NULL one belongs to no product - which
				// is not this product either, so it counts. `<>` alone would drop those rows.
				'query' => "SELECT c.`id`, c.`product_id` AS owner FROM `#__cbx_calculations` c
								WHERE c.`id` IN (%s) AND (c.`product_id` <> :productId OR c.`product_id` IS NULL)",
			),
		);

	}

	/**
	 * Which of these ids belong to pages, questions, answers or detail panes of OTHER products here.
	 *
	 * @param int   $productId
	 * @param array $idsByModel [model class => ids]
	 * @return array [model class => ids]
	 */
	public static function getIdsOfOtherProducts($productId, array $idsByModel) {

		$db = KenedoPlatform::getDb();
		$found = array();

		// A map that was kept by an older version names the models as they were named then
		$idsByModel = \Rovexo\CbxCore\Framework\Compat\NewNames::inKeys($idsByModel);

		foreach (self::getOwnershipQueries() as $modelClass => $spec) {

			// A calculation may be shared between products
			if ($modelClass === \Rovexo\CbxCore\Configurator\Models\CalculationsModel::class || empty($idsByModel[$modelClass])) {
				continue;
			}

			$db->setPreparedQuery(sprintf($spec['query'], implode(',', array_map('intval', $idsByModel[$modelClass]))), array('productId' => (int) $productId));

			foreach ($db->loadObjectList() as $row) {
				$found[$modelClass][] = (int) $row->id;
			}
		}

		return $found;
	}

	/**
	 * Checks a package against this install.
	 *
	 * `$options['reassignConflictingIds']` answers the one question validation cannot decide for itself:
	 * when the package wants to keep IDs that belong to OTHER products here, may the import give those
	 * particular records new IDs instead? Without it an ID clash is a blocker; with it, it becomes a
	 * warning to acknowledge and `reassignIds` names the records that will be renumbered.
	 *
	 * @param string $zipPath
	 * @param string $mode
	 * @param array  $options
	 * @return array{findings:array[], resolvedReferences:array, products:array[], canProceed:bool, warningKinds:string[], reassignIds:array, hasIdConflicts:bool}
	 */
	public static function validatePackage($zipPath, $mode, array $options = array()) {

		$findings = array();
		$resolvedReferences = array();
		$products = array();
		$isHidden = !empty($options['isHidden']);

		// What stays hidden overwrites nothing, so records of other products never have to give way either
		$reassign = $isHidden || !empty($options['reassignConflictingIds']);
		$idConflicts = array();

		$manifest = ConfigboxProductTransferHelper::readManifest($zipPath);

		self::checkFormatVersion($manifest, $findings);
		self::checkCbxVersions($manifest, $findings);

		$packageTags = array();

		foreach ($manifest['products'] ?? array() as $manifestProduct) {

			$package = ConfigboxProductTransferHelper::readProductPackage($zipPath, $manifestProduct['id']);

			$products[] = self::validateProduct($package, $mode, $findings, $resolvedReferences, $reassign, $idConflicts, $isHidden);

			self::collectLanguageTags($package['tree'] ?? array(), $packageTags);

		}

		self::checkLanguages($packageTags, $findings);

		$warningKinds = array();

		foreach ($findings as $finding) {
			if ($finding['level'] === self::LEVEL_WARNING && !in_array($finding['kind'], $warningKinds, true)) {
				$warningKinds[] = $finding['kind'];
			}
		}

		$levelCounts = array(self::LEVEL_BLOCKER => 0, self::LEVEL_WARNING => 0, self::LEVEL_NOTICE => 0);

		foreach ($findings as $finding) {
			$levelCounts[$finding['level']] = ($levelCounts[$finding['level']] ?? 0) + 1;
		}

		ConfigboxProductTransferHelper::trace('Product import: checked '.$zipPath.' in '.$mode.' mode'
			.($reassign ? ' with reassignment offered' : '').' - '.count($products).' product(s), '
			.$levelCounts[self::LEVEL_BLOCKER].' blocker(s), '.$levelCounts[self::LEVEL_WARNING].' warning(s), '
			.$levelCounts[self::LEVEL_NOTICE].' notice(s).');

		// A BLOCKED CHECK IS LOGGED, a clean one is not. The support question this feature generates is
		// "it says it cannot import and I do not understand why", and the answer has to survive the
		// operator closing the screen. Warnings are the operator's business and stay in the debug trace.
		if (self::hasBlocker($findings)) {

			$blockers = array();

			foreach ($findings as $finding) {
				if ($finding['level'] === self::LEVEL_BLOCKER) {
					$blockers[] = $finding['message'];
				}
			}

			ConfigboxProductTransferHelper::logProblem('Product import: refused '.$zipPath.' in '.$mode.' mode'
				.($reassign ? ' (with new ids offered)' : '').'. Blockers: '.implode(' | ', $blockers));

		}

		return array(
			'findings'           => $findings,
			'resolvedReferences' => $resolvedReferences,
			'products'           => $products,
			'canProceed'         => !self::hasBlocker($findings),
			'warningKinds'       => $warningKinds,
			// Which records would be renumbered, per model - empty unless the caller asked for it. The
			// importer needs exactly this, and re-deriving it there would be a second implementation of
			// the ownership check that could disagree with the one the operator was shown.
			'reassignIds'        => $reassign ? $idConflicts : array(),
			// True whether or not reassignment was asked for, so the screen can offer the choice.
			'hasIdConflicts'     => !empty($idConflicts),
		);

	}

	/**
	 * @param array[] $findings
	 * @return bool
	 */
	public static function hasBlocker(array $findings) {

		foreach ($findings as $finding) {
			if ($finding['level'] === self::LEVEL_BLOCKER) {
				return true;
			}
		}

		return false;

	}

	// ---------------------------------------------------------------------------------------------
	// Package-level checks
	// ---------------------------------------------------------------------------------------------

	/**
	 * A package written by a LATER format than this build knows is a blocker; an earlier one is fine,
	 * because the reader is the thing that changed and it knows what the old shape was.
	 *
	 * @param array   $manifest
	 * @param array[] $findings
	 * @return void
	 */
	protected static function checkFormatVersion(array $manifest, array &$findings) {

		$version = (int)($manifest['formatVersion'] ?? 0);

		if ($version === 0) {
			$findings[] = self::finding(self::LEVEL_BLOCKER, 'format',
				KText::_('This file does not look like a ConfigBox product package.'));
			return;
		}

		if ($version > ConfigboxProductTransferHelper::FORMAT_VERSION) {
			$findings[] = self::finding(self::LEVEL_BLOCKER, 'format',
				KText::sprintf('This package was written in format version %s, and this ConfigBox reads up to version %s. Update ConfigBox on this site, then import again.',
					$version, ConfigboxProductTransferHelper::FORMAT_VERSION));
		}

	}

	/**
	 * Compares the exporting install's CBX versions with this one's - core and customization layer.
	 *
	 * Always a warning. Two installs on different versions very often exchange products perfectly
	 * well; what the operator needs is to know before rather than after.
	 *
	 * @param array   $manifest
	 * @param array[] $findings
	 * @return void
	 */
	protected static function checkCbxVersions(array $manifest, array &$findings) {

		$here = ConfigboxProductTransferHelper::getVersionInfo();
		$there = $manifest['source']['versions'] ?? array('core' => NULL, 'customization' => NULL);

		if (($there['core'] ?? NULL) !== $here['core']) {
			$findings[] = self::finding(self::LEVEL_WARNING, self::KIND_VERSION,
				KText::sprintf('The package was exported from ConfigBox %s and this site runs %s. Fields added or changed between the two may not import cleanly.',
					self::describeVersion($there['core'] ?? NULL),
					self::describeVersion($here['core'])));
		}

		if (($there['customization'] ?? NULL) !== $here['customization']) {
			$findings[] = self::finding(self::LEVEL_WARNING, self::KIND_VERSION,
				KText::sprintf('The customization layer differs: the package comes from %s, this site is on %s. Custom fields present on one site and not the other are the usual cause of a partial import.',
					self::describeVersion($there['customization'] ?? NULL),
					self::describeVersion($here['customization'])));
		}

	}

	/**
	 * Names the package's languages that do not land under their own tag here.
	 *
	 * A package from a site whose English is en-US imported into a shop on en-GB used to drop every English
	 * text without a word, and the products were missing from the English lists. Now a tag this site lacks
	 * is taken over by the active tag of the same language (a notice says which to which), and a language
	 * this site has no active tag for at all is a warning: its texts are not imported, and that is the
	 * operator's decision. @see KenedoLanguageHelper::getTransferLanguageMapping, which the import follows too.
	 *
	 * @param string[] $packageTags Tags the package carries texts for
	 * @param array[]  $findings
	 * @return void
	 */
	protected static function checkLanguages(array $packageTags, array &$findings) {

		$activeTags = array_keys(KenedoLanguageHelper::getActiveLanguages());
		$mapping = KenedoLanguageHelper::getTransferLanguageMapping($packageTags, $activeTags);

		foreach ($mapping['missing'] as $tag) {
			$findings[] = self::finding(self::LEVEL_WARNING, self::KIND_LANGUAGE,
				sprintf(KText::_('PT_FINDING_LANGUAGE_MISSING', 'The package has texts in %s, a language this site has no active language for. Those texts are not imported.'),
					self::describeLanguage($tag)));
		}

		foreach ($mapping['mapped'] as $tag => $targetTags) {

			$targets = array();

			foreach ($targetTags as $targetTag) {
				$targets[] = self::describeLanguage($targetTag);
			}

			$findings[] = self::finding(self::LEVEL_NOTICE, self::KIND_LANGUAGE,
				sprintf(KText::_('PT_FINDING_LANGUAGE_MAPPED', 'The package has texts in %s, which this site does not have. They are imported as %s, the same language on this site.'),
					self::describeLanguage($tag), implode(', ', $targets)));

		}

	}

	/**
	 * Gathers the language tags of every translatable field in a product's record tree.
	 *
	 * @param array    $node     A node of the package's tree (modelName, record, childRecords, propertyChildEntries)
	 * @param string[] $tags     Collected
	 * @return void
	 */
	protected static function collectLanguageTags(array $node, array &$tags) {

		if (!empty($node['modelName']) && !empty($node['record'])) {

			try {
				$properties = KenedoModel::getModel($node['modelName'])->getProperties();
			}
			catch (Throwable $e) {
				// A model this install does not know is reported by the import itself
				$properties = array();
			}

			foreach ($properties as $property) {
				if ($property instanceof KenedoPropertyTranslatable) {
					foreach (KenedoLanguageHelper::getTagsInTransferRecord($node['record'], $property->propertyName) as $tag) {
						if (!in_array($tag, $tags, true)) {
							$tags[] = $tag;
						}
					}
				}
			}

		}

		foreach ($node['childRecords'] ?? array() as $childNode) {
			self::collectLanguageTags((array) $childNode, $tags);
		}

		foreach ($node['propertyChildEntries'] ?? array() as $entryNodes) {
			foreach ((array) $entryNodes as $entryNode) {
				self::collectLanguageTags((array) $entryNode, $tags);
			}
		}

	}

	/**
	 * "en-US (English)" - the tag says which variant, the name says what it is to somebody who does not read tags.
	 *
	 * @param string $tag
	 * @return string
	 */
	protected static function describeLanguage($tag) {

		if (!class_exists('Locale')) {
			return $tag;
		}

		$name = (string) Locale::getDisplayLanguage(str_replace('-', '_', $tag), str_replace('-', '_', KText::getLanguageTag()));

		if ($name === '' || strcasecmp($name, KenedoLanguageHelper::getBaseLanguage($tag)) === 0) {
			return $tag;
		}

		return $tag.' ('.$name.')';

	}

	/**
	 * @param string|null $version
	 * @return string
	 */
	protected static function describeVersion($version) {
		return ($version === NULL || $version === '') ? KText::_('no version recorded') : $version;
	}

	// ---------------------------------------------------------------------------------------------
	// Per-product checks
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param array   $package
	 * @param string  $mode
	 * @param array[] $findings
	 * @param array   $resolvedReferences
	 * @return array A summary of what this product's import would do
	 */
	protected static function validateProduct(array $package, $mode, array &$findings, array &$resolvedReferences, $reassign = false, array &$idConflicts = array(), $isHidden = false) {

		$label = self::describeProduct($package);

		$summary = array(
			'productId' => $package['productId'],
			'sku'       => $package['sku'],
			'title'     => $package['title'],
			'label'     => $label,
			'counts'    => array(),
			'willPrune' => array(),
		);

		foreach ($package['ownedIds'] as $modelName => $ids) {
			$summary['counts'][ConfigboxProductTransferHelper::getShortModelName($modelName)] = count($ids);
		}

		self::resolveExternalReferences($package, $label, $findings, $resolvedReferences);

		if ($mode === ConfigboxProductTransferImportHelper::MODE_EXACT) {
			self::checkExactModeTarget($package, $label, $findings, $summary, $reassign, $idConflicts, $isHidden);
		}

		return $summary;

	}

	/**
	 * Looks for each of the package's outward references on this install, by the name it was
	 * exported under, and records what it resolved to.
	 *
	 * Matching is by DISPLAY NAME rather than by ID because the ID means nothing here - the target's
	 * tax class 3 is not the source's. A reference that resolves to nothing is a warning, or a
	 * blocker when the property is required and the record therefore cannot be stored without it.
	 *
	 * @param array   $package
	 * @param string  $label
	 * @param array[] $findings
	 * @param array   $resolvedReferences
	 * @return void
	 */
	protected static function resolveExternalReferences(array $package, $label, array &$findings, array &$resolvedReferences) {

		// One finding per distinct missing thing, not per record that mentions it - a tax class used
		// by forty answers is one problem, not forty.
		$reported = array();

		// REQUIRED REFERENCES FIRST. The finding is made for the first reference to a missing thing, and
		// the rest are passed over - so a price override naming customer group #7 (not required: a warning)
		// ahead of a record that cannot exist without that group (required: a blocker) used to swallow the
		// blocker, and the import then died on the NOT NULL column.
		$references = array_merge(
			array_filter($package['externalReferences'], function($reference) { return !empty($reference['required']); }),
			array_filter($package['externalReferences'], function($reference) { return empty($reference['required']); })
		);

		foreach ($references as $reference) {

			$key = $reference['model'].'|'.$reference['id'];

			if (isset($reported[$key])) {
				continue;
			}

			// A pseudo join stores a string key that means the same on both installs, so there is
			// nothing to resolve - only to confirm it exists here.
			if (!empty($reference['isPseudo'])) {

				if (!self::pseudoJoinValueExists($reference)) {
					$reported[$key] = true;
					$findings[] = self::finding(self::LEVEL_WARNING, self::KIND_MISSING_REF,
						KText::sprintf('%s uses "%s" for %s, which this site does not have. The field will fall back to its default.',
							$label, $reference['id'], $reference['property']),
						$reference['path']);
				}

				continue;
			}

			$targetId = self::findByDisplayValue($reference);

			if ($targetId !== NULL) {
				$resolvedReferences[$reference['model']][$reference['id']] = $targetId;
				continue;
			}

			$reported[$key] = true;

			$what = ConfigboxProductTransferHelper::getShortModelName($reference['model']);
			$named = ($reference['displayValue'] === NULL || $reference['displayValue'] === '')
				? KText::sprintf('#%s', $reference['id'])
				: '"'.$reference['displayValue'].'"';

			// A customer group the site does not have never stops the import: what hangs on it - a price or
			// calculation override for the group, a sales partner rate row - is left out, and the product
			// comes across without it. @see ConfigboxProductTransferImportHelper::SKIPPABLE_REFERENCE_MODELS
			if (ConfigboxProductTransferImportHelper::isSkippableReference($reference['model'])) {
				$findings[] = self::finding(self::LEVEL_WARNING, self::KIND_MISSING_REF,
					sprintf(KText::_('PT_FINDING_CUSTOMER_GROUP_MISSING', '%s: customer group %s not found on this site. Prices and sales partner rates for it are skipped.'),
						$label, $named),
					$reference['path']);
				continue;
			}

			if (!empty($reference['required'])) {
				$findings[] = self::finding(self::LEVEL_BLOCKER, self::KIND_MISSING_REF,
					KText::sprintf('%s needs the %s %s, which does not exist on this site. Create it, then import again.',
						$label, $what, $named),
					$reference['path']);
			}
			else {
				$findings[] = self::finding(self::LEVEL_WARNING, self::KIND_MISSING_REF,
					KText::sprintf('%s refers to the %s %s, which does not exist on this site. That field will be left empty.',
						$label, $what, $named),
					$reference['path']);
			}

		}

	}

	/**
	 * Finds a record of the referenced model whose display column carries the exported value.
	 *
	 * @param array $reference
	 * @return int|null
	 */
	protected static function findByDisplayValue(array $reference) {

		if ($reference['displayValue'] === NULL || $reference['displayValue'] === '') {
			return NULL;
		}

		try {
			$model = KenedoModel::getModel($reference['model']);
		}
		catch (Throwable $e) {
			// A package from a site with a model this one does not have. Reported by the caller as an
			// unresolved reference, which is exactly what it is.
			return NULL;
		}

		$displayKey = $reference['displayKey'] ?: 'title';

		// A TRANSLATABLE display field IS NOT A COLUMN. A product list's title lives in
		// #__cbx_strings, so asking the lists table for a `title` column fails outright with
		// "Unknown column 'title' in 'where clause'" - which is how this was found. Tax classes and
		// customer groups keep their title as a real column, so a direct query works for them and is
		// worth keeping: it is one indexed lookup rather than loading a table.
		if (self::tableHasColumn($model->getTableName(), $displayKey)) {

			$db = KenedoPlatform::getDb();

			$db->setPreparedQuery(
				"SELECT `".$model->getTableKey()."` FROM `".$model->getTableName()."` WHERE `".$displayKey."` = :displayValue LIMIT 1",
				array('displayValue' => $reference['displayValue'])
			);

			$found = $db->loadResult();

			return ($found === NULL || $found === '') ? NULL : (int)$found;

		}

		// Otherwise ask the MODEL, which resolves translatable fields as it loads. These are reference
		// tables - lists, tax classes, groups - so this is tens of rows, not a scan of a catalogue.
		try {
			$records = $model->getRecords();
		}
		catch (Throwable $e) {
			return NULL;
		}

		$tableKey = $model->getTableKey();

		foreach ($records as $record) {
			if (isset($record->{$displayKey}) && (string)$record->{$displayKey} === (string)$reference['displayValue']) {
				return (int)$record->{$tableKey};
			}
		}

		return NULL;

	}

	/**
	 * @param string $tableName
	 * @param string $column
	 * @return bool
	 */
	protected static function tableHasColumn($tableName, $column) {

		static $columns = array();

		if (!isset($columns[$tableName])) {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SHOW COLUMNS FROM `".$tableName."`");

			$columns[$tableName] = array();

			foreach ($db->loadObjectList() as $col) {
				$columns[$tableName][$col->Field] = true;
			}

		}

		return isset($columns[$tableName][$column]);

	}

	/**
	 * Whether a pseudo join's stored key - a template folder, a connector name - exists here.
	 *
	 * A pseudo join's options come from a model METHOD rather than a table, and which method differs
	 * per property, so the check calls the `modelMethod` the export recorded alongside the model.
	 * @see KenedoPropertyJoin::getExportReference
	 *
	 * ANYTHING THIS CANNOT DETERMINE ANSWERS YES, and that is deliberate rather than lazy. A package
	 * written before `modelMethod` was recorded, a model this install does not have, a method that
	 * throws - none of those are evidence the value is missing, and reporting a template as missing
	 * when it is not would teach operators to click past the warning that matters.
	 *
	 * @param array $reference
	 * @return bool
	 */
	protected static function pseudoJoinValueExists(array $reference) {

		$modelMethod = $reference['modelMethod'] ?? NULL;

		if (!$modelMethod) {
			return true;
		}

		try {

			$model = KenedoModel::getModel($reference['model']);

			if (!method_exists($model, $modelMethod)) {
				return true;
			}

			$options = $model->{$modelMethod}();

		}
		catch (Throwable $e) {
			ConfigboxProductTransferHelper::logProblem('Product transfer: could not list the options of '.$reference['model'].'::'.$modelMethod.'() to check "'.$reference['id'].'" - treating it as present. '.$e->getMessage());
			return true;
		}

		if (!is_array($options) && !is_object($options)) {
			return true;
		}

		// The stored key, not the display one. @see KenedoPropertyJoin::getExportReference
		$key = $reference['keyField'] ?? NULL;

		if (!$key) {
			$key = 'value';
		}
		$wanted = (string)$reference['id'];

		foreach ($options as $optionKey => $option) {

			// Option lists come in three shapes across the models that produce them: records carrying
			// the key as a property, plain arrays, and maps whose ARRAY KEY is the stored value.
			if (is_object($option) && isset($option->{$key}) && (string)$option->{$key} === $wanted) {
				return true;
			}

			if (is_array($option) && isset($option[$key]) && (string)$option[$key] === $wanted) {
				return true;
			}

			if ((string)$optionKey === $wanted) {
				return true;
			}

		}

		return false;

	}

	// ---------------------------------------------------------------------------------------------
	// Exact mode - what would be overwritten and what would be removed
	// ---------------------------------------------------------------------------------------------

	/**
	 * Reports what an exact-ID import would replace and remove on this install.
	 *
	 * The two dangers are different and are kept apart. Removing a question that a live cart
	 * references SUCCEEDS and silently takes the cart rows with it, because that foreign key
	 * cascades - so it is a warning about data loss. Removing one that a calculation matrix uses as
	 * an axis FAILS, because that foreign key does not cascade - so it is a blocker, and the operator
	 * has to clear the matrix first.
	 *
	 * @param array   $package
	 * @param string  $label
	 * @param array[] $findings
	 * @param array   $summary
	 * @return void
	 */
	protected static function checkExactModeTarget(array $package, $label, array &$findings, array &$summary, $reassign = false, array &$idConflicts = array(), $isHidden = false) {

		$db = KenedoPlatform::getDb();

		$productId = (int)$package['productId'];

		// Whoever else already holds the IDs this package wants. Checked BEFORE the product-exists
		// branch, because it is just as possible when the product is absent: the product being gone
		// says nothing about who is using question 4711 here.
		self::checkIdOwnership($package, $label, $findings, $summary, $reassign, $idConflicts);

		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_products` WHERE `id` = :id", array('id' => $productId));

		if ((int)$db->loadResult() === 0) {
			$findings[] = self::finding(self::LEVEL_NOTICE, self::KIND_OVERWRITE,
				KText::sprintf('%s does not exist on this site yet and will be created with the IDs it has in the package.', $label));
			return;
		}

		if ($isHidden) {
			$findings[] = self::finding(self::LEVEL_NOTICE, self::KIND_OVERWRITE,
				sprintf(KText::_('PT_FINDING_WORKING_COPY', '%s already exists on this site. The import goes into a working copy of it: visitors keep seeing the product as it is until you release the copy in the builder.'), $label));
			return;
		}

		$findings[] = self::finding(self::LEVEL_WARNING, self::KIND_OVERWRITE,
			KText::sprintf('%s already exists on this site and will be overwritten.', $label));

		$questionsToPrune = self::getQuestionsToPrune($package);
		$answersToPrune = self::getAnswersToPrune($package);
		$pagesToPrune = self::getPagesToPrune($package);

		$summary['willPrune'] = array(
			'pages'     => count($pagesToPrune),
			'questions' => count($questionsToPrune),
			'answers'   => count($answersToPrune),
		);

		if (!$questionsToPrune && !$answersToPrune && !$pagesToPrune) {
			return;
		}

		$findings[] = self::finding(self::LEVEL_NOTICE, self::KIND_OVERWRITE,
			KText::sprintf('%s: %s page(s), %s question(s) and %s answer(s) on this site are not in the package and will be removed.',
				$label, count($pagesToPrune), count($questionsToPrune), count($answersToPrune)));

		self::checkPruneAgainstCarts($questionsToPrune, $label, $findings);
		self::checkPruneAgainstCalculations($questionsToPrune, $package['ownedIds'][\Rovexo\CbxCore\Configurator\Models\CalculationsModel::class] ?? array(), $label, $findings);

	}

	/**
	 * Are the IDs this package wants to keep actually free - or do they belong to OTHER products here?
	 *
	 * THE GAP THIS CLOSES. Exact-ID mode took an ID collision to mean "the same record", and it is not:
	 * two installs allocate from the same sequence, so question 4711 on a staging site and question
	 * 4711 on the live site are the same NUMBER and, very often, completely unrelated records. The
	 * import wrote the package's record over whatever held that ID, so a question belonging to another
	 * product was silently replaced - retitled, re-typed, re-priced, moved onto this product's page -
	 * and that other product quietly changed behaviour. Nothing complained, because every foreign key
	 * still pointed at a row that existed. `checkExactModeTarget` only ever asked whether the PRODUCT
	 * id existed.
	 *
	 * A BLOCKER, and deliberately not an acknowledgeable warning. The other findings on this screen are
	 * about records the operator owns and can reason about: their product, their carts. This one is
	 * about damage to a DIFFERENT product they very likely were not thinking about, and there is a
	 * correct answer available - import the colliding records under new IDs - so proceeding as-is is
	 * never the right call. The reassignment offer is the follow-up; until it exists the import stops
	 * here rather than corrupting something.
	 *
	 * @param array   $package
	 * @param string  $label
	 * @param array[] $findings
	 * @param array   $summary
	 * @return void
	 */
	protected static function checkIdOwnership(array $package, $label, array &$findings, array &$summary, $reassign = false, array &$idConflicts = array()) {

		$db = KenedoPlatform::getDb();
		$productId = (int)$package['productId'];
		$conflicts = array();

		foreach (self::getOwnershipQueries() as $modelName => $spec) {

			$ids = array_map('intval', $package['ownedIds'][$modelName] ?? array());

			if (!$ids) {
				continue;
			}

			// The ID list is interpolated as integers rather than bound: it is an IN list of arbitrary
			// length, every element has been through intval, and setPreparedQuery's expansion is not
			// worth the indirection for a list this code produced itself.
			$db->setPreparedQuery(sprintf($spec['query'], implode(',', $ids)), array('productId' => $productId));

			$rows = $db->loadObjectList();

			// A calculation that belongs to no product but is used by THIS one is the same record, not somebody
			// else's. Without this a product with such a calculation could not be put back from its own backup.
			if ($rows && $modelName === \Rovexo\CbxCore\Configurator\Models\CalculationsModel::class && KenedoModel::getModel('ConfigboxModelProducts')->getRecord($productId)) {
				$usedIds = ConfigboxProductTransferHelper::getCalculationIds($productId);
				$rows = array_filter($rows, function($row) use ($usedIds) {
					return $row->owner !== NULL || !in_array((int) $row->id, $usedIds, true);
				});
			}

			foreach ($rows as $row) {
				$conflicts[$modelName][] = array(
					'id'    => (int)$row->id,
					'owner' => ($row->owner === NULL) ? NULL : (int)$row->owner,
					'what'  => $spec['label'],
				);
			}

		}

		$summary['idConflicts'] = $conflicts;

		if (!$conflicts) {
			return;
		}

		// Hand the ids up so the importer can be told exactly which records to renumber, and so the
		// screen can offer the choice at all.
		foreach ($conflicts as $modelName => $rows) {
			foreach ($rows as $row) {
				$idConflicts[$modelName][] = (int)$row['id'];
			}
		}

		foreach ($conflicts as $rows) {

			// Name the first few and count the rest - forty conflicting answers is one decision, and a
			// message listing forty IDs is one nobody reads.
			$named = array();

			foreach (array_slice($rows, 0, 5) as $row) {
				$named[] = ($row['owner'] === NULL)
					? KText::sprintf('%s #%s (belongs to no product)', $row['what'], $row['id'])
					: KText::sprintf('%s #%s (belongs to product %s)', $row['what'], $row['id'], $row['owner']);
			}

			$more = count($rows) - count($named);

			$listed = implode(', ', $named).($more > 0 ? ' '.KText::sprintf('and %s more', $more) : '');

			// WORDING. The operator does not think in record IDs, so the message leads with what is at
			// stake - another product would change - and names the items so they can go and look. The
			// two variants differ in what happens next, not in how alarming they sound.
			//
			// AND IT SAYS "under new IDs" WITHOUT SAYING HOW. Three surfaces read these findings and the
			// how is different in each: the screen puts the labelled choice directly under them, the CLI
			// has --new-ids, MCP has new_ids. A message telling a deploy script to "choose the option
			// below" is a message pointing at a screen nobody is looking at, so each surface names its
			// own way in and this one names only the outcome.
			if ($reassign) {
				$findings[] = self::finding(self::LEVEL_WARNING, self::KIND_ID_CONFLICT,
					KText::sprintf('%s: %s item(s) in this package share an ID with items belonging to other products here (%s). Those %s item(s) will be added under new IDs, so the other products are left untouched. Everything inside the imported product that refers to them is updated to match.',
						$label, count($rows), $listed, count($rows)));
			}
			else {
				$findings[] = self::finding(self::LEVEL_BLOCKER, self::KIND_ID_CONFLICT,
					KText::sprintf('%s: %s item(s) in this package share an ID with items belonging to other products here (%s). Replacing them would change those other products, so the import stops here. Those items can be imported under new IDs instead, which leaves the other products exactly as they are.',
						$label, count($rows), $listed));
			}

		}

	}

	/**
	 * Live cart rows that reference a question about to be removed. The foreign key cascades, so the
	 * delete succeeds and the cart data goes with it - which is why this is surfaced rather than
	 * discovered afterwards.
	 *
	 * @param int[]   $questionIds
	 * @param string  $label
	 * @param array[] $findings
	 * @return void
	 */
	protected static function checkPruneAgainstCarts(array $questionIds, $label, array &$findings) {

		if (!$questionIds) {
			return;
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery(
			"SELECT COUNT(*) FROM `#__cbx_cart_position_configurations` WHERE `question_id` IN (:ids)",
			array('ids' => $questionIds)
		);

		$affected = (int)$db->loadResult();

		if ($affected === 0) {
			return;
		}

		$findings[] = self::finding(self::LEVEL_WARNING, self::KIND_CART_DATA_LOSS,
			KText::sprintf('%s: removing those questions will also delete %s saved configuration row(s) from customers\' carts. This cannot be undone.',
				$label, $affected));

	}

	/**
	 * Calculation matrices and code calculations that use a question about to be removed as an axis
	 * or an argument. Those foreign keys do NOT cascade, so the delete is refused by the database and
	 * the whole import would fail - hence a blocker with a name the operator can act on.
	 *
	 * A calculation the package brings is written anew before anything is removed, so it does not count.
	 *
	 * @param int[]   $questionIds
	 * @param int[]   $packageCalculationIds
	 * @param string  $label
	 * @param array[] $findings
	 * @return void
	 */
	protected static function checkPruneAgainstCalculations(array $questionIds, array $packageCalculationIds, $label, array &$findings) {

		if (!$questionIds) {
			return;
		}

		$db = KenedoPlatform::getDb();

		// 0 is nobody's id: an empty list is no SQL
		$written = array_merge(array(0), array_map('intval', $packageCalculationIds));

		$db->setPreparedQuery(
			"SELECT DISTINCT c.`name` FROM `#__cbx_calculation_matrices` cm
				JOIN `#__cbx_calculations` c ON c.`id` = cm.`id`
				WHERE (cm.`column_question_id` IN (:ids) OR cm.`row_question_id` IN (:ids2) OR cm.`multiquestionid` IN (:ids3))
				  AND c.`id` NOT IN (:written)",
			array('written' => $written, 'ids' => $questionIds, 'ids2' => $questionIds, 'ids3' => $questionIds)
		);

		$blocking = $db->loadResultList();

		$db->setPreparedQuery(
			"SELECT DISTINCT c.`name` FROM `#__cbx_calculation_codes` cc
				JOIN `#__cbx_calculations` c ON c.`id` = cc.`id`
				WHERE (cc.`question_id_a` IN (:ids) OR cc.`question_id_b` IN (:ids2)
				   OR cc.`question_id_c` IN (:ids3) OR cc.`question_id_d` IN (:ids4))
				  AND c.`id` NOT IN (:written)",
			array('written' => $written, 'ids' => $questionIds, 'ids2' => $questionIds, 'ids3' => $questionIds, 'ids4' => $questionIds)
		);

		$blocking = array_merge($blocking, $db->loadResultList());

		if (!$blocking) {
			return;
		}

		$findings[] = self::finding(self::LEVEL_BLOCKER, self::KIND_OVERWRITE,
			KText::sprintf('%s: questions that would be removed are still used by the calculation(s) %s. The database will refuse to delete them. Point those calculations elsewhere, then import again.',
				$label, '"'.implode('", "', array_unique($blocking)).'"'));

	}

	/**
	 * @param array $package
	 * @return int[]
	 */
	protected static function getQuestionsToPrune(array $package) {

		return self::getIdsNotInPackage(
			"SELECT q.`id` FROM `#__cbx_questions` q
				JOIN `#__cbx_pages` pg ON q.`page_id` = pg.`id`
				WHERE pg.`product_id` = :productId",
			(int)$package['productId'],
			$package['ownedIds'][\Rovexo\CbxCore\Catalog\Models\QuestionsModel::class] ?? array()
		);

	}

	/**
	 * @param array $package
	 * @return int[]
	 */
	protected static function getAnswersToPrune(array $package) {

		return self::getIdsNotInPackage(
			"SELECT a.`id` FROM `#__cbx_answers` a
				JOIN `#__cbx_questions` q ON a.`question_id` = q.`id`
				JOIN `#__cbx_pages` pg ON q.`page_id` = pg.`id`
				WHERE pg.`product_id` = :productId",
			(int)$package['productId'],
			$package['ownedIds'][\Rovexo\CbxCore\Catalog\Models\AnswersModel::class] ?? array()
		);

	}

	/**
	 * @param array $package
	 * @return int[]
	 */
	protected static function getPagesToPrune(array $package) {

		return self::getIdsNotInPackage(
			"SELECT pg.`id` FROM `#__cbx_pages` pg WHERE pg.`product_id` = :productId",
			(int)$package['productId'],
			$package['ownedIds'][\Rovexo\CbxCore\Catalog\Models\PagesModel::class] ?? array()
		);

	}

	/**
	 * @param string $selectSql
	 * @param int    $productId
	 * @param int[]  $keepIds
	 * @return int[]
	 */
	protected static function getIdsNotInPackage($selectSql, $productId, array $keepIds) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery($selectSql, array('productId' => $productId));

		$existing = array_map('intval', $db->loadResultList());

		return array_values(array_diff($existing, array_map('intval', $keepIds)));

	}

	// ---------------------------------------------------------------------------------------------

	/**
	 * @param array $package
	 * @return string
	 */
	protected static function describeProduct(array $package) {

		$title = $package['title'] !== '' ? $package['title'] : KText::sprintf('Product %s', $package['productId']);

		return $package['sku'] !== '' ? $title.' ('.$package['sku'].')' : $title;

	}

	/**
	 * @param string      $level
	 * @param string      $kind
	 * @param string      $message
	 * @param string|null $where
	 * @return array
	 */
	protected static function finding($level, $kind, $message, $where = NULL) {

		return array(
			'level'   => $level,
			'kind'    => $kind,
			'message' => $message,
			'where'   => $where,
		);

	}

}
