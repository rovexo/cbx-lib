<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.29 - the one vocabulary reaches every rule column a model declares.
 *
 * 3.8.26 brought the question conditions and terms onto one vocabulary (`selected`, `field`, flat, an
 * int questionId) - in the three columns it named: the rules on questions, the rules on answers and
 * the formulas. A customization may declare a `rule`-typed property of its own (on a model of its own,
 * or added to a core model through model_property_customization), and 3.5.2 had already found and
 * converted those columns by walking the models. 3.8.26 did not, so such a column still held
 * `selectedAnswer.id`, which the question condition read as a field the question does not declare -
 * a condition that never held, with nothing logged.
 *
 * This script walks the models the way 3.5.2 did and normalizes every `rule`-typed column that 3.8.26
 * did not cover. The question condition and term classes normalize on read as well now, so a rule
 * that arrives from a column no model declares evaluates correctly either way; this script makes the
 * stored data read the current way, which is what the editors, the API and the transfer expect.
 *
 * `calculationOverride` columns hold no question conditions (a calculation id per group), so they are
 * not touched. Idempotent: normalize() leaves a value in the current vocabulary alone.
 *
 * @see ConfigboxRulesJsonHelper::normalizeColumn()
 * @see helpers/updates/3.8.26.php
 */

$db = KenedoPlatform::getDb();

// Covered by 3.8.26 - the formulas column is not a model property and is not found by the walk anyway
$done = array(
	'#__configbox_questions.rules' => true,
	'#__configbox_answers.rules'   => true,
);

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
		// A model gets its rule columns from its own definitions or from a model_property_customization
		// file, so every model is a candidate; the prefilter only skips files that are not models.
		$src = file_get_contents($file);
		if (preg_match('/class\s+ConfigboxModel[A-Za-z0-9_]+\s+extends\s+/', $src) !== 1) {
			continue;
		}
		$candidateClasses['ConfigboxModel'.ucfirst(basename($file, '.php'))] = true;
	}

}

// The component's models are classes under src/ since 4.1.0 (compat/mvc-map.php names them) and have no file in
// models/ any more: each of them is a candidate, as each model file was.
foreach (\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->getMovedClasses() as $movedRow) {
	if ($movedRow[0] === 'model') {
		$candidateClasses['ConfigboxModel'.ucfirst($movedRow[1])] = true;
	}
}

foreach (array_keys($candidateClasses) as $modelClass) {

	// A broken model must not abort the migration
	try {
		$model = KenedoModel::getModel($modelClass);
		// Two of the component's models are plain classes without properties (ConfigboxModelOption,
		// ConfigboxModelQuotation): the file prefilter above left them out when they were files in models/.
		if (!($model instanceof KenedoModel)) {
			continue;
		}
		$properties = $model->getProperties();
	}
	catch (Throwable $e) {
		KLog::log('3.8.29: could not load model "'.$modelClass.'" for rule column discovery - skipping ('.$e->getMessage().')', 'upgrade_errors');
		continue;
	}

	foreach ($properties as $property) {

		if (strtolower((string) $property->getType()) !== 'rule') {
			continue;
		}

		if ($property->getPropertyDefinition('storeExternally')) {
			$table = $property->getPropertyDefinition('foreignTableName');
		}
		else {
			$table = $model->getTableName();
		}

		$column = $property->getTableColumnName();

		if (!$table || !$column || isset($done[$table.'.'.$column])) {
			continue;
		}

		$done[$table.'.'.$column] = true;

		if (ConfigboxUpdateHelper::tableExists($table) == false || ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
			continue;
		}

		ConfigboxRulesJsonHelper::normalizeColumn($table, $column, $modelClass.' '.$column.' rule', '3.8.29');

	}

}

// Rules are cached with the records they sit on
ConfigboxCacheHelper::purgeCache();
