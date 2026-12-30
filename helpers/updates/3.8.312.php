<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.312 - repair rules and formulas that still use the words from before 3.5.2.
 *
 * 3.5.2 renamed "element" to "question" inside the stored rule and formula JSON (elementId ->
 * questionId, ElementAttribute -> QuestionProperty, selectedOption. -> selectedAnswer.). It found the
 * rule columns by asking the models for their properties. When it ran inside a Joomla package upload
 * (the old classes still in memory), the questions model could not answer - it reads a setting the
 * same script only creates later, and the old CbSettings threw on it. Those sites kept every question
 * rule in the old words, and the storefront then refused the product with "No class found for
 * condition type ElementAttribute". 3.5.2 now names the stock columns itself and the installer no
 * longer migrates with old classes; this script mends the sites that already went through it.
 *
 * For every rule on a question, an answer or a materials list item or group, and every formula, that
 * still carries one of the old words: the same rename 3.5.2 does, then the 3.8.26 normalisation
 * (ConfigboxRulesJsonHelper::normalize), so the result reads exactly like a rule written today. Rows
 * without the old words are not touched, so the script can run again. A value that does not decode as
 * JSON is left as it is and named in the migration log.
 */

$db = KenedoPlatform::getDb();

$renameFieldPath = function($value) {
	if (!is_string($value)) {
		return $value;
	}
	$value = str_replace('selectedOption.', 'selectedAnswer.', $value);
	$value = str_replace('regardingOption.', 'regardingAnswer.', $value);
	return $value;
};

$renameNode = function($node) use (&$renameNode, $renameFieldPath) {
	if (!is_array($node)) {
		return $renameFieldPath($node);
	}
	$out = array();
	foreach ($node as $key => $value) {
		$newKey = ($key === 'elementId') ? 'questionId' : $key;
		$newValue = $renameNode($value);
		if ($newKey === 'type' && $newValue === 'ElementAttribute') {
			$newValue = 'QuestionProperty';
		}
		$out[$newKey] = $newValue;
	}
	return $out;
};

$targets = array(
	array('table' => '#__configbox_questions',            'column' => 'rules', 'what' => 'question rule'),
	array('table' => '#__configbox_answers',              'column' => 'rules', 'what' => 'answer rule'),
	array('table' => '#__configbox_bom_items',            'column' => 'rules', 'what' => 'materials item rule'),
	array('table' => '#__configbox_bom_groups',           'column' => 'rules', 'what' => 'materials group rule'),
	array('table' => '#__configbox_calculation_formulas', 'column' => 'calc',  'what' => 'formula'),
);

$repairedAny = false;

foreach ($targets as $target) {

	if (ConfigboxUpdateHelper::tableExists($target['table']) == false || ConfigboxUpdateHelper::tableFieldExists($target['table'], $target['column']) == false) {
		continue;
	}

	$column = $target['column'];

	$db->setQuery("SELECT `id`, `".$column."` AS `json` FROM `".$target['table']."`
		WHERE `".$column."` LIKE '%elementId%' OR `".$column."` LIKE '%ElementAttribute%'
		OR `".$column."` LIKE '%selectedOption.%' OR `".$column."` LIKE '%regardingOption.%'");
	$rows = $db->loadObjectList();

	if (empty($rows)) {
		continue;
	}

	$repaired = 0;

	foreach ($rows as $row) {

		$decoded = json_decode($row->json, true);

		if (!is_array($decoded)) {
			KLog::log('3.8.312: '.$target['what'].' '.$row->id.' is not valid JSON and was left as it is: '.$row->json, 'upgrade_errors');
			continue;
		}

		$renamed = json_encode($renameNode($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		// normalize() answers null when there is nothing more to change
		$normalized = ConfigboxRulesJsonHelper::normalize($renamed);
		$final = ($normalized === null) ? $renamed : $normalized;

		if ($final === $row->json) {
			continue;
		}

		$db->setPreparedQuery("UPDATE `".$target['table']."` SET `".$column."` = :json WHERE `id` = :id", array('json' => $final, 'id' => (int) $row->id));
		$db->query();
		$repaired++;

	}

	if ($repaired) {
		$repairedAny = true;
	}

	KLog::log('3.8.312: '.$target['what'].'s in the words from before 3.5.2: '.count($rows).' found, '.$repaired.' repaired.', 'upgrade_errors');

}

// Rules and formulas are cached with the products they sit on
if ($repairedAny) {
	ConfigboxCacheHelper::purgeCache();
}
