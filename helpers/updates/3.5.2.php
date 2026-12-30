<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Update 3.5.2 — rename the "element" entity to "question" (CB4 breaking change), DB half.
 *
 * Runs in two passes, IN THIS ORDER (the order matters):
 *
 *   PASS A — stored-data transforms (while the schema is still "element"-named):
 *     A1. rule / calculationOverride inline JSON, discovered MODEL-DRIVEN: instantiate every model that
 *         declares such a property (found by scanning stock + customization model dirs), read its
 *         EFFECTIVE getProperties() (so model_property_customization overrides are honoured), resolve the
 *         table+column each is stored in (honouring storeExternally/foreignTableName), and transform it.
 *     A2. the calc-term JSON in calculation_formulas.calc — it has no property definition (raw column),
 *         so model discovery can't see it; transformed explicitly.
 *     A3. the calc-code DSL tokens in calculation_codes.code (ElementAttribute( -> QuestionProperty(, …).
 *     JSON transform: key "elementId" -> "questionId", type value "ElementAttribute" -> "QuestionProperty"
 *     (the "regarding" sentinel VALUE is preserved untouched).
 *
 *   PASS B — schema renames (must come AFTER pass A, which needs the pre-rename table names):
 *     B1. table  #__configbox_elements -> #__configbox_questions
 *     B2. the *element_id* FK columns (+ their 8 FK constraints and indexes) -> *question_id*
 *     B3. the no-FK element_id column (order_configurations) -> question_id
 *     B4. the feature columns -> question_* (incl. the frozen order-history columns)
 *
 * It is idempotent: every block is guarded so a re-run (or a resume after a partial failure) is safe.
 * The i18n table (#__configbox_strings) needs NO change — its `type` is a numeric langType and `key` is
 * the element/question id, both preserved by RENAME TABLE.
 *
 * Joomla core columns sltxh_extensions.element / sltxh_updates.element are deliberately NOT touched.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

// ===================================================================================================
// Shared JSON transform used by pass A.
// ===================================================================================================

/**
 * Recursively transform a decoded rules/calc structure:
 *  - rename array key  elementId -> questionId  (value kept verbatim, incl. the "regarding" sentinel)
 *  - rename the string value "ElementAttribute" -> "QuestionProperty" wherever it appears as a `type`
 *  - rename the field-path tokens in `field` / `fieldPath` string values:
 *      selectedOption. -> selectedAnswer.   and   regardingOption. -> regardingAnswer.
 *    (the option entity became "answer"; the engine's getField / condition classes now resolve these
 *    crumbs as selectedAnswer / regardingAnswer, so the stored paths must match or the rule/calc breaks.)
 */
$transformFieldPath = function($value) {
	if (!is_string($value)) {
		return $value;
	}
	// Only the two path-prefix tokens change; the trailing parts (.id, .assignment_custom_1,
	// .option_custom_1, .weight, .basePriceStatic, …) are unchanged. Anchor on the dot so we only touch
	// path prefixes, never a stray word.
	$value = str_replace('selectedOption.', 'selectedAnswer.', $value);
	$value = str_replace('regardingOption.', 'regardingAnswer.', $value);
	return $value;
};

$transformNode = function($node) use (&$transformNode, $transformFieldPath) {
	if (!is_array($node)) {
		return $transformFieldPath($node);
	}
	$out = array();
	foreach ($node as $k => $v) {
		$newKey = ($k === 'elementId') ? 'questionId' : $k;
		$newVal = $transformNode($v);
		if ($newKey === 'type' && $newVal === 'ElementAttribute') {
			$newVal = 'QuestionProperty';
		}
		$out[$newKey] = $newVal;
	}
	return $out;
};

/**
 * Model classes are renamed together with this migration, so a model's getTableName() may already report
 * the POST-rename table name (e.g. #__configbox_questions) while pass A still runs against the PRE-rename
 * schema (#__configbox_elements). Map the reported name back to the table that actually exists right now,
 * so discovery finds the rows to transform regardless of code/DB ordering. Idempotent on re-runs (once the
 * table is renamed, the post-rename name exists and is used directly).
 */
$resolveLiveTable = function($table) {
	static $renamedTables = array(
		'#__configbox_questions' => '#__configbox_elements',
		// The answers collapse (3.5.3) folds xref_element_option + options into
		// #__configbox_answers, but ConfigboxModelAdminAnswers already reports the post-collapse
		// name. Pass A runs before 3.5.3, so the rule JSON still lives in the xref table - without
		// this entry those rows are silently skipped and keep their pre-rename elementId tokens.
		'#__configbox_answers' => '#__configbox_xref_element_option',
	);
	if (ConfigboxUpdateHelper::tableExists($table)) {
		return $table;
	}
	if (isset($renamedTables[$table]) && ConfigboxUpdateHelper::tableExists($renamedTables[$table])) {
		return $renamedTables[$table];
	}
	return $table;
};

/**
 * Decode -> transform -> re-encode every row of $table.$column that still contains element tokens.
 * Guarded/idempotent: converted rows contain no "elementId"/"ElementAttribute" and are skipped on re-run.
 */
$transformJsonColumn = function($table, $column, $idColumn = 'id') use ($db, $transformNode, $resolveLiveTable) {
	$requestedTable = $table;
	$table = $resolveLiveTable($table);
	// A table that does not exist yet holds no rules to lose (the materials tables come with later
	// scripts on an upgrade from 3.4), so that says nothing in the log.
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}
	if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
		// A discovered column we cannot reach is a silent data-loss risk (the rows keep their pre-rename
		// tokens and nothing reports it), so leave a trace rather than returning quietly.
		KLog::log('3.5.2 rename: skipping "'.$requestedTable.'.'.$column.'" - resolved to "'.$table.'" which has no such table/column. Rule JSON in it (if any) keeps its element tokens.', 'upgrade_errors');
		return;
	}
	$db->setQuery("SELECT `".$idColumn."` AS rid, `".$column."` AS payload FROM `".$table."` WHERE `".$column."` LIKE '%elementId%' OR `".$column."` LIKE '%ElementAttribute%'");
	$rows = $db->loadObjectList();
	if (empty($rows)) {
		return;
	}
	// The rows are written back 200 at a time as one UPDATE ... SET col = CASE id WHEN ... END, inside
	// one transaction per column. One UPDATE per row, each committing on its own, made the 29,000 rules
	// of a large catalogue take 14 s here - the round trips and the commits, not the work. A failure
	// rolls the column back whole; the LIKE filter above then finds the same rows pending on the re-run,
	// so the script stays idempotent either way.
	$db->startTransaction();
	try {
		$pending = array();
		$flush = function() use (&$pending, $db, $table, $column, $idColumn) {
			if (count($pending) == 0) {
				return;
			}
			$cases = '';
			foreach ($pending as $rid => $json) {
				$cases .= " WHEN ".(int)$rid." THEN '".$db->getEscaped($json)."'";
			}
			$db->setQuery("UPDATE `".$table."` SET `".$column."` = CASE `".$idColumn."`".$cases." END WHERE `".$idColumn."` IN (".implode(',', array_keys($pending)).")");
			$db->query();
			$pending = array();
		};
		foreach ($rows as $row) {
			$decoded = json_decode($row->payload, true);
			if ($decoded === null) {
				// Not valid JSON (shouldn't happen for these columns) — leave it untouched rather than corrupt it.
				continue;
			}
			$converted = $transformNode($decoded);
			$pending[(int)$row->rid] = json_encode($converted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
			if (count($pending) >= 200) {
				$flush();
			}
		}
		$flush();
		$db->commitTransaction();
	}
	catch (Throwable $e) {
		$db->rollbackTransaction();
		throw $e;
	}
};

// ---------------------------------------------------------------------------------------------------
// A1) Model-driven discovery of inline rule / calculationOverride JSON columns.
//
// Instead of hardcoding a column list (which silently skips any custom rules column a site added), we
// ask the models themselves. Candidate models are those whose stock or customization source declares a
// rule / calculationOverride property. For each, we read the EFFECTIVE property set via getProperties()
// (merging model_property_customization overrides) and transform whichever table+column each such
// property is stored in — honouring storeExternally/foreignTableName.
//
// This pass runs while the schema is still element-named, but the model classes were renamed together with
// this migration, so getTableName() already reports the POST-rename table (#__configbox_questions). The
// $resolveLiveTable() helper (used inside transformJsonColumn) maps that back to the table that actually
// exists right now (#__configbox_elements), so discovery still finds the rows to transform. The
// 'calculation' property type is a plain int FK to a formula row (no inline JSON), so it is intentionally
// NOT in this set; the formula JSON itself is handled in A2.
// ---------------------------------------------------------------------------------------------------

$inlineJsonTypes = array('rule', 'calculationoverride'); // matched case-insensitively (defs use 'calculationOverride')

$modelDirs = array(
	KenedoPlatform::p()->getComponentDir('com_configbox').'/models',
	KenedoPlatform::p()->getDirCustomization().'/models',
);
$candidateClasses = array();
foreach ($modelDirs as $modelDir) {
	if (!is_dir($modelDir)) {
		continue;
	}
	foreach (glob($modelDir.'/*.php') as $file) {
		$src = file_get_contents($file);
		// Cheap pre-filter: only bother with files that mention a rule/override property type.
		if (preg_match("/'type'\\s*=>\\s*'(rule|calculationOverride)'/i", $src) !== 1) {
			continue;
		}
		$base = basename($file, '.php');
		// These models all live in com_configbox: class = ConfigboxModel<Ucfirst(base)>.
		$candidateClasses['ConfigboxModel'.ucfirst($base)] = true;
	}
}

// The component's models are classes under src/ since 4.1.0 (compat/mvc-map.php names them) and have no file in
// models/ any more: the same pre-filter, on the file each class is in.
foreach (\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->getMovedClasses() as $movedClass => $movedRow) {
	if ($movedRow[0] !== 'model') {
		continue;
	}
	$src = (string) @file_get_contents(KenedoPlatform::p()->getComponentDir('com_configbox').'/src/'.strtr(substr($movedClass, strlen('Rovexo\\CbxCore\\')), '\\', '/').'.php');
	if (preg_match("/'type'\\s*=>\\s*'(rule|calculationOverride)'/i", $src) !== 1) {
		continue;
	}
	$candidateClasses['ConfigboxModel'.ucfirst($movedRow[1])] = true;
}

$transformedColumns = array(); // guard against transforming the same table.column twice

// The stock rule columns first, named explicitly. Discovery alone missed them on real upgrades: it
// asks the models for their properties, and ConfigboxModelQuestions reads the setting
// label_question_custom_1, which pass B4c below only creates (from label_element_custom_1). When this
// script ran inside a Joomla package upload, the CbSettings in memory was still the old one (the system
// plugin loads it before the files are copied) and threw on the unknown key; the questions model was
// skipped, every question rule kept its "ElementAttribute" tokens, and the configurator failed with "No
// class found for condition type ElementAttribute". Discovery still runs afterwards for custom models
// and columns.
$stockRuleColumns = array(
	array('#__configbox_elements', 'rules'),
	array('#__configbox_xref_element_option', 'rules'),
);
foreach ($stockRuleColumns as $stockRuleColumn) {
	list($stockTable, $stockColumn) = $stockRuleColumn;
	if (ConfigboxUpdateHelper::tableExists($stockTable) && ConfigboxUpdateHelper::tableFieldExists($stockTable, $stockColumn)) {
		$transformJsonColumn($stockTable, $stockColumn);
	}
}

foreach (array_keys($candidateClasses) as $modelClass) {

	// Instantiate defensively — a broken custom model must not abort the whole migration.
	try {
		$model = KenedoModel::getModel($modelClass);
	}
	catch (Throwable $e) {
		KLog::log('3.5.2 rename: could not load model "'.$modelClass.'" for rule/calc JSON discovery - skipping ('.$e->getMessage().')', 'upgrade_errors');
		continue;
	}
	if (!$model) {
		continue;
	}

	try {
		$properties = $model->getProperties(); // effective (post-customization) KenedoProperty[]
	}
	catch (Throwable $e) {
		KLog::log('3.5.2 rename: getProperties() failed for "'.$modelClass.'" - skipping ('.$e->getMessage().')', 'upgrade_errors');
		continue;
	}

	foreach ($properties as $property) {

		if (in_array(strtolower($property->getType()), $inlineJsonTypes, true) == false) {
			continue;
		}

		// Resolve where this property's data is physically stored.
		if ($property->getPropertyDefinition('storeExternally')) {
			$table = $property->getPropertyDefinition('foreignTableName');
		}
		else {
			$table = $model->getTableName();
		}
		$column = $property->getTableColumnName();

		if (!$table || !$column) {
			continue;
		}

		$sig = $table.'.'.$column;
		if (isset($transformedColumns[$sig])) {
			continue;
		}
		$transformedColumns[$sig] = true;

		$transformJsonColumn($table, $column);
	}
}

// ---------------------------------------------------------------------------------------------------
// A2) Explicit: the calc-term JSON in calculation_formulas.calc has NO property definition (the formulas
//     model handles it as a raw column), so model discovery cannot see it. Transform it explicitly.
// ---------------------------------------------------------------------------------------------------

$transformJsonColumn('#__configbox_calculation_formulas', 'calc');

// ---------------------------------------------------------------------------------------------------
// A3) Calc-code DSL rewrite in #__configbox_calculation_codes.code (user-authored function tokens +
//     field-path tokens). Function tokens are matched case-insensitively (the parser matches upper-case
//     too). Order matters:
//       - ElementPriceRecurring BEFORE ElementPrice (prefix collision)
//       - RegardingElement BEFORE the bare Element* forms (so "Element" inside it isn't half-renamed)
//     Only the "(" call forms are rewritten for functions, so identifiers that merely contain "element"
//     are untouched. The field-path tokens selectedOption./regardingOption. -> selectedAnswer./
//     regardingAnswer. are rewritten too (anchored on the dot), same rename as the JSON field paths.
// ---------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_calculation_codes') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_calculation_codes', 'code')) {

	// old-token => new-token, applied in this exact order (case-insensitive).
	$dslMap = array(
		'ElementPriceRecurring(' => 'QuestionPriceRecurring(',
		'RegardingElement('      => 'RegardingQuestion(',
		'ElementPrice('          => 'QuestionPrice(',
		'ElementAttribute('      => 'QuestionProperty(',
		'ElementEntry('          => 'QuestionSelection(',
	);

	// Field-path tokens (case-sensitive; anchored on the dot so only path prefixes are touched).
	$dslFieldPathMap = array(
		'selectedOption.'  => 'selectedAnswer.',
		'regardingOption.' => 'regardingAnswer.',
	);

	// Catch rows that still carry either the old function tokens OR the old field-path tokens.
	$db->setQuery("SELECT `id` AS rid, `code` AS payload FROM `#__configbox_calculation_codes`
		WHERE `code` LIKE '%Element%' OR `code` LIKE '%selectedOption.%' OR `code` LIKE '%regardingOption.%'");
	$rows = $db->loadObjectList();
	if (!empty($rows)) {
		foreach ($rows as $row) {
			$code = $row->payload;
			foreach ($dslMap as $old => $new) {
				$code = preg_replace('/' . preg_quote($old, '/') . '/i', $new, $code);
			}
			foreach ($dslFieldPathMap as $old => $new) {
				$code = str_replace($old, $new, $code);
			}
			if ($code !== $row->payload) {
				$db->setQuery("UPDATE `#__configbox_calculation_codes` SET `code` = '".$db->getEscaped($code)."' WHERE `id` = ".(int)$row->rid);
				$db->query();
			}
		}
	}
}

// ===================================================================================================
// PASS B — schema renames. From here on the schema stops being "element"-named. Helpers first.
// ===================================================================================================

/**
 * Rename a column only if the old name still exists and the new one does not yet.
 * $definition is the full column definition MySQL needs for CHANGE (type + null + default).
 */
$renameColumn = function($table, $old, $new, $definition) use ($db) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}
	$hasOld = ConfigboxUpdateHelper::tableFieldExists($table, $old);
	$hasNew = ConfigboxUpdateHelper::tableFieldExists($table, $new);
	if ($hasOld && !$hasNew) {
		$db->setQuery("ALTER TABLE `".$table."` CHANGE `".$old."` `".$new."` ".$definition);
		$db->query();
	}
};

// Drop an FK by the column it sits on (name-independent — survives MySQL auto-naming).
$dropFkOnColumn = function($table, $column) use ($db) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}
	$fk = ConfigboxUpdateHelper::getFkConstraintName($table, $column);
	if ($fk !== '') {
		$db->setQuery("ALTER TABLE `".$table."` DROP FOREIGN KEY `".$fk."`");
		$db->query();
	}
};

// Rename an index if the old-named index exists and the new one doesn't.
$renameIndex = function($table, $old, $new) use ($db) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}
	$hasOld = ConfigboxUpdateHelper::keyExists($table, $old);
	$hasNew = ConfigboxUpdateHelper::keyExists($table, $new);
	if ($hasOld && !$hasNew) {
		$db->setQuery("ALTER TABLE `".$table."` RENAME INDEX `".$old."` TO `".$new."`");
		$db->query();
	}
};

// Add an FK on a column pointing at #__configbox_questions.id, only if absent.
$addQuestionFk = function($table, $column, $onDelete, $onUpdate) use ($db) {
	if (ConfigboxUpdateHelper::tableExists($table) == false || ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
		return;
	}
	if (ConfigboxUpdateHelper::getFkConstraintName($table, $column) === '') {
		$db->setQuery("ALTER TABLE `".$table."` ADD FOREIGN KEY (`".$column."`) REFERENCES `#__configbox_questions` (`id`) ON DELETE ".$onDelete." ON UPDATE ".$onUpdate);
		$db->query();
	}
};

// ---------------------------------------------------------------------------------------------------
// B0) Decouple customization side tables: remove any FK that a #__configbox_external_* table holds on
//     #__configbox_elements, BEFORE the rename.
//
//     Policy (see docs/migration-to-cb4/): tables following the documented #__configbox_external_*
//     convention get their constraints on retiring/renamed core tables REMOVED by the migration - and
//     deliberately NOT re-created afterwards; re-adding constraints on behalf of schema the core does
//     not own is brittle. The data and the id columns are untouched and keep matching (the rename
//     preserves ids), so a site that wants the integrity back re-adds the constraint from its own
//     customization update script. The docs state that FKs may get removed.
//
//     Tables OUTSIDE the convention are left entirely alone - a RENAME TABLE carries inbound
//     constraints to the new name automatically (InnoDB updates the referencing definitions), so their
//     FKs simply follow #__configbox_elements to its new name and keep working.
// ---------------------------------------------------------------------------------------------------

$liveElements = str_replace('#__', $db->getPrefix(), '#__configbox_elements');
$db->setQuery("
SELECT k.`TABLE_NAME` AS tbl, k.`COLUMN_NAME` AS col, k.`CONSTRAINT_NAME` AS name
FROM `information_schema`.`KEY_COLUMN_USAGE` AS k
WHERE k.`CONSTRAINT_SCHEMA` = DATABASE()
AND k.`REFERENCED_TABLE_NAME` = '".$db->getEscaped($liveElements)."'
AND k.`TABLE_NAME` != '".$db->getEscaped($liveElements)."'");

foreach ($db->loadObjectList() as $fk) {

	// Only the documented customization convention; anything else keeps its FK (it follows the rename).
	if (strpos($fk->tbl, $db->getPrefix().'configbox_external_') !== 0) {
		continue;
	}

	$db->setQuery("ALTER TABLE `".$fk->tbl."` DROP FOREIGN KEY `".$fk->name."`");
	$db->query();

	KLog::log('3.5.2 rename: removed FK "'.$fk->name.'" ('.$fk->tbl.'.'.$fk->col.' -> #__configbox_elements) because the table is being renamed to #__configbox_questions and the migration does not carry customization constraints across (by policy - see docs/migration-to-cb4/). Data and ids are untouched, so '.$fk->col.' still matches #__configbox_questions.id - re-add the constraint from a customization update script if you want the integrity enforced again.', 'upgrade_errors');

}

// ---------------------------------------------------------------------------------------------------
// B1) Rename the main table  #__configbox_elements -> #__configbox_questions
//     (the table's own outgoing FKs — to products/pages — follow the rename automatically)
// ---------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_elements') && ConfigboxUpdateHelper::tableExists('#__configbox_questions') == false) {
	$db->setQuery("RENAME TABLE `#__configbox_elements` TO `#__configbox_questions`");
	$db->query();
}

// ---------------------------------------------------------------------------------------------------
// B2) FK-bearing element_id columns: drop FK -> CHANGE column -> rename index -> re-add FK.
//     The referenced table is now #__configbox_questions (renamed in B1).
//
//     calculation_codes.element_id_a..d  (ibfk_2..5, NO ACTION / NO ACTION)
//     calculation_matrices.column_element_id (ibfk_2), row_element_id (ibfk_3), multielementid (ibfk_4)
//     cart_position_configurations.element_id (ibfk_3, CASCADE / CASCADE)
// ---------------------------------------------------------------------------------------------------

// B2a. drop the 8 FKs (by column, so it works no matter how MySQL named them)
$dropFkOnColumn('#__configbox_calculation_codes', 'element_id_a');
$dropFkOnColumn('#__configbox_calculation_codes', 'element_id_b');
$dropFkOnColumn('#__configbox_calculation_codes', 'element_id_c');
$dropFkOnColumn('#__configbox_calculation_codes', 'element_id_d');
$dropFkOnColumn('#__configbox_calculation_matrices', 'column_element_id');
$dropFkOnColumn('#__configbox_calculation_matrices', 'row_element_id');
$dropFkOnColumn('#__configbox_calculation_matrices', 'multielementid');
$dropFkOnColumn('#__configbox_cart_position_configurations', 'element_id');

// B2b. rename the columns (int unsigned NULL for every one of these FK columns)
$renameColumn('#__configbox_calculation_codes', 'element_id_a', 'question_id_a', 'INT UNSIGNED NULL');
$renameColumn('#__configbox_calculation_codes', 'element_id_b', 'question_id_b', 'INT UNSIGNED NULL');
$renameColumn('#__configbox_calculation_codes', 'element_id_c', 'question_id_c', 'INT UNSIGNED NULL');
$renameColumn('#__configbox_calculation_codes', 'element_id_d', 'question_id_d', 'INT UNSIGNED NULL');
$renameColumn('#__configbox_calculation_matrices', 'column_element_id', 'column_question_id', 'INT UNSIGNED NULL');
$renameColumn('#__configbox_calculation_matrices', 'row_element_id', 'row_question_id', 'INT UNSIGNED NULL');
$renameColumn('#__configbox_calculation_matrices', 'multielementid', 'multiquestionid', 'INT UNSIGNED NULL');
$renameColumn('#__configbox_cart_position_configurations', 'element_id', 'question_id', 'INT UNSIGNED NULL');

// B2c. rename the indexes that carried the old column names
$renameIndex('#__configbox_calculation_codes', 'element_id_a', 'question_id_a');
$renameIndex('#__configbox_calculation_codes', 'element_id_b', 'question_id_b');
$renameIndex('#__configbox_calculation_codes', 'element_id_c', 'question_id_c');
$renameIndex('#__configbox_calculation_codes', 'element_id_d', 'question_id_d');
$renameIndex('#__configbox_calculation_matrices', 'column_element_id', 'column_question_id');
$renameIndex('#__configbox_calculation_matrices', 'row_element_id', 'row_question_id');
$renameIndex('#__configbox_calculation_matrices', 'multielementid', 'multiquestionid');
$renameIndex('#__configbox_cart_position_configurations', 'element_id', 'question_id');

// B2d. re-add the 8 FKs on the renamed columns, pointing at #__configbox_questions
$addQuestionFk('#__configbox_calculation_codes', 'question_id_a', 'NO ACTION', 'NO ACTION');
$addQuestionFk('#__configbox_calculation_codes', 'question_id_b', 'NO ACTION', 'NO ACTION');
$addQuestionFk('#__configbox_calculation_codes', 'question_id_c', 'NO ACTION', 'NO ACTION');
$addQuestionFk('#__configbox_calculation_codes', 'question_id_d', 'NO ACTION', 'NO ACTION');
$addQuestionFk('#__configbox_calculation_matrices', 'column_question_id', 'NO ACTION', 'NO ACTION');
$addQuestionFk('#__configbox_calculation_matrices', 'row_question_id', 'NO ACTION', 'NO ACTION');
$addQuestionFk('#__configbox_calculation_matrices', 'multiquestionid', 'NO ACTION', 'NO ACTION');
$addQuestionFk('#__configbox_cart_position_configurations', 'question_id', 'CASCADE', 'CASCADE');

// ---------------------------------------------------------------------------------------------------
// B3) No-FK element_id columns (plain MUL index named "element_id")
//     cbcheckout_order_configurations.element_id
//
// #__configbox_answers is deliberately NOT handled here: on an upgrade it does not exist yet (the
// option/xref collapse that creates it runs in 3.5.3), so these calls would silently no-op. 3.5.3
// creates the column as question_id directly.
// ---------------------------------------------------------------------------------------------------

$renameColumn('#__cbcheckout_order_configurations', 'element_id', 'question_id', 'INT UNSIGNED NULL');
$renameIndex('#__cbcheckout_order_configurations', 'element_id', 'question_id');

// ---------------------------------------------------------------------------------------------------
// B4) Feature columns (decision 3b — rename all, incl. frozen order history)
//     NB: exact per-table definitions preserved.
// ---------------------------------------------------------------------------------------------------

// B4a. configbox_questions (was configbox_elements): custom_1..4 varchar(255), css_classes varchar(100)
$renameColumn('#__configbox_questions', 'element_custom_1', 'question_custom_1', "VARCHAR(255) NOT NULL DEFAULT ''");
$renameColumn('#__configbox_questions', 'element_custom_2', 'question_custom_2', "VARCHAR(255) NOT NULL DEFAULT ''");
$renameColumn('#__configbox_questions', 'element_custom_3', 'question_custom_3', "VARCHAR(255) NOT NULL DEFAULT ''");
$renameColumn('#__configbox_questions', 'element_custom_4', 'question_custom_4', "VARCHAR(255) NOT NULL DEFAULT ''");
$renameColumn('#__configbox_questions', 'element_css_classes', 'question_css_classes', "VARCHAR(100) NOT NULL DEFAULT ''");

// B4b. cbcheckout_order_configurations frozen order-history: custom_1..4 TEXT, type varchar(30), code varchar(255)
$renameColumn('#__cbcheckout_order_configurations', 'element_custom_1', 'question_custom_1', 'TEXT NOT NULL');
$renameColumn('#__cbcheckout_order_configurations', 'element_custom_2', 'question_custom_2', 'TEXT NOT NULL');
$renameColumn('#__cbcheckout_order_configurations', 'element_custom_3', 'question_custom_3', 'TEXT NOT NULL');
$renameColumn('#__cbcheckout_order_configurations', 'element_custom_4', 'question_custom_4', 'TEXT NOT NULL');
$renameColumn('#__cbcheckout_order_configurations', 'element_type', 'question_type', 'VARCHAR(30) NOT NULL');
$renameColumn('#__cbcheckout_order_configurations', 'element_code', 'question_code', "VARCHAR(255) NOT NULL DEFAULT ''");

// B4c. config: label_element_custom_1..4 TEXT NULL, label_element_custom_translatable_1..2 TEXT NULL,
//      pm_*_show_element(price)s VARCHAR(1)
$renameColumn('#__configbox_config', 'label_element_custom_1', 'label_question_custom_1', 'TEXT NULL');
$renameColumn('#__configbox_config', 'label_element_custom_2', 'label_question_custom_2', 'TEXT NULL');
$renameColumn('#__configbox_config', 'label_element_custom_3', 'label_question_custom_3', 'TEXT NULL');
$renameColumn('#__configbox_config', 'label_element_custom_4', 'label_question_custom_4', 'TEXT NULL');
$renameColumn('#__configbox_config', 'label_element_custom_translatable_1', 'label_question_custom_translatable_1', 'TEXT NULL');
$renameColumn('#__configbox_config', 'label_element_custom_translatable_2', 'label_question_custom_translatable_2', 'TEXT NULL');
$renameColumn('#__configbox_config', 'pm_regular_show_elements', 'pm_regular_show_questions', "VARCHAR(1) NOT NULL DEFAULT '1'");
$renameColumn('#__configbox_config', 'pm_regular_show_elementprices', 'pm_regular_show_questionprices', "VARCHAR(1) NOT NULL DEFAULT '1'");
$renameColumn('#__configbox_config', 'pm_recurring_show_elements', 'pm_recurring_show_questions', "VARCHAR(1) NOT NULL DEFAULT '1'");
$renameColumn('#__configbox_config', 'pm_recurring_show_elementprices', 'pm_recurring_show_questionprices', "VARCHAR(1) NOT NULL DEFAULT '1'");

// B4d. products: pm_*_show_element(price)s INT NULL DEFAULT 2
$renameColumn('#__configbox_products', 'pm_regular_show_elements', 'pm_regular_show_questions', 'INT NULL DEFAULT 2');
$renameColumn('#__configbox_products', 'pm_regular_show_elementprices', 'pm_regular_show_questionprices', 'INT NULL DEFAULT 2');
$renameColumn('#__configbox_products', 'pm_recurring_show_elements', 'pm_recurring_show_questions', 'INT NULL DEFAULT 2');
$renameColumn('#__configbox_products', 'pm_recurring_show_elementprices', 'pm_recurring_show_questionprices', 'INT NULL DEFAULT 2');
