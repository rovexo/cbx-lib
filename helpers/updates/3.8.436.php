<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.436 - the earliest and latest date of a calendar question can be a fixed date or a calculated one.
 *
 *   calendar_date_min, calendar_date_max   the fixed date
 *   calendar_calc_min, calendar_calc_max   the calculation that returns the date
 *
 * calendar_validation_type_min / _max keep their values `none` and `days` and learn `date` and `calculated`.
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_questions')) {

	foreach (array('calendar_date_min', 'calendar_date_max') as $column) {
		if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_questions', $column) == false) {
			$db->setQuery("ALTER TABLE `#__configbox_questions` ADD `".$column."` DATE NULL DEFAULT NULL");
			$db->query();
		}
	}

	// The type of the column referenced, whatever this install has there
	$db->setQuery("SHOW COLUMNS FROM `#__configbox_calculations` LIKE 'id'");
	$idColumn = $db->loadObject();

	foreach (array('calendar_calc_min', 'calendar_calc_max') as $column) {

		if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_questions', $column) == false) {
			$db->setQuery("ALTER TABLE `#__configbox_questions` ADD `".$column."` ".$idColumn->Type." NULL DEFAULT NULL");
			$db->query();
		}

		if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_questions', $column) == '') {
			$db->setQuery("
				ALTER TABLE `#__configbox_questions`
				ADD CONSTRAINT `#__configbox_questions_fk_".$column."` FOREIGN KEY (`".$column."`) REFERENCES `#__configbox_calculations` (`id`)
				ON DELETE SET NULL ON UPDATE CASCADE
			");
			$db->query();
		}

	}

}
