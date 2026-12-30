<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.26 - one vocabulary for the question conditions and terms.
 *
 * Rule conditions and formula terms that read a question used to name the selection three ways
 * (`selectedAnswer.id`, `selection`, `selected`), name the field two ways (`field` in a rule,
 * `fieldPath` in a formula) and, in data written before 3.6, nest the fields under a `data`
 * wrapper. The question types now declare their fields once (ConfigboxQuestion::getRuleFields / getCalcFields), and
 * the stored data is brought onto that one vocabulary here: `selected`, `field`, flat.
 *
 * Every rule on a question or an answer and every formula is rewritten in place; a value that
 * already reads the current way is left alone, so the script can run again. A value that does
 * not decode as JSON is left alone too and named in the migration log - nothing is dropped.
 *
 * @see ConfigboxRulesJsonHelper::normalize()
 */

$db = KenedoPlatform::getDb();

$targets = array(
	array('table' => '#__configbox_questions',            'column' => 'rules', 'what' => 'question rule'),
	array('table' => '#__configbox_answers',              'column' => 'rules', 'what' => 'answer rule'),
	array('table' => '#__configbox_calculation_formulas', 'column' => 'calc',  'what' => 'formula'),
);

foreach ($targets as $target) {

	if (ConfigboxUpdateHelper::tableExists($target['table']) == false) {
		continue;
	}

	$db->setQuery("SELECT `id`, `".$target['column']."` AS `json` FROM `".$target['table']."` WHERE `".$target['column']."` IS NOT NULL AND `".$target['column']."` <> '' AND `".$target['column']."` <> '[]'");
	$rows = $db->loadObjectList();

	$rewritten = 0;

	// Written back 200 rows at a time as one prepared UPDATE ... SET col = CASE id WHEN ? THEN ? ... END,
	// inside one transaction per target. One statement per row, each committing on its own, made the
	// 27,000 answer rules of a large catalogue take 8 s here - round trips and commits, not work. A
	// failure rolls the target back whole; the re-run finds the same rows unnormalised and does them again.
	$db->startTransaction();

	try {

		$pending = array();

		$flush = function() use (&$pending, &$rewritten, $db, $target) {
			if (count($pending) == 0) {
				return;
			}
			$params = array();
			foreach ($pending as $id => $json) {
				$params[] = (int) $id;
				$params[] = $json;
			}
			$db->setPreparedQuery(
				"UPDATE `".$target['table']."` SET `".$target['column']."` = CASE `id`".str_repeat(" WHEN ? THEN ?", count($pending))." END"
				." WHERE `id` IN (".implode(',', array_keys($pending)).")",
				$params
			);
			$db->query();
			$rewritten += count($pending);
			$pending = array();
		};

		foreach ($rows as $row) {

			if (json_decode($row->json, true) === null) {
				KLog::log('3.8.26: '.$target['what'].' '.$row->id.' is not valid JSON and was left as it is: '.$row->json, 'upgrade_errors');
				continue;
			}

			$normalized = ConfigboxRulesJsonHelper::normalize($row->json);

			if ($normalized === null) {
				continue;
			}

			$pending[(int) $row->id] = $normalized;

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

	KLog::log('3.8.26: rewrote '.$rewritten.' of '.count($rows).' '.$target['what'].'s to the current vocabulary.', 'upgrade_errors');

}

// Rules are cached with the questions and answers they sit on
ConfigboxCacheHelper::purgeCache();
