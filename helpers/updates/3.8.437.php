<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.437 - the question type "Text with calculated values" (`calculatedinfo`, ConfigboxQuestionCalculatedinfo): the
 * calculations whose results stand in its text (info_calculation_1 to _5), the decimal places of each and those of
 * the weight. The text itself is translatable (langType 164, #__configbox_strings).
 *
 * All columns are nullable: only this type uses them.
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21: 3.8.428 was the highest.)
 */

$db = KenedoPlatform::getDb();

$columns = ConfigboxUpdateHelper::getColumnNames('#__configbox_questions');
$adds = array();

for ($i = 1; $i <= 5; $i++) {
	if (!isset($columns['info_calculation_'.$i])) {
		$adds[] = 'ADD `info_calculation_'.$i.'` INT UNSIGNED NULL DEFAULT NULL';
	}
	if (!isset($columns['info_decimals_'.$i])) {
		$adds[] = 'ADD `info_decimals_'.$i.'` TINYINT UNSIGNED NULL DEFAULT NULL';
	}
}

if (!isset($columns['info_decimals_weight'])) {
	$adds[] = 'ADD `info_decimals_weight` TINYINT UNSIGNED NULL DEFAULT NULL';
}

if (count($adds)) {
	$db->setQuery('ALTER TABLE `#__configbox_questions` '.implode(', ', $adds));
	$db->query();
}

$constraints = array();

for ($i = 1; $i <= 5; $i++) {
	if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_questions', 'info_calculation_'.$i) == '') {
		$constraints[] = 'ADD FOREIGN KEY (`info_calculation_'.$i.'`) REFERENCES `#__configbox_calculations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE';
	}
}

if (count($constraints)) {
	$db->setQuery('ALTER TABLE `#__configbox_questions` '.implode(', ', $constraints));
	$db->query();
}
