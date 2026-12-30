<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.16 — legacy '' becomes NULL in questions.calendar_first_day.
 *
 * The column is a nullable dropdown ('locale'/'monday'/'sunday'); since the strict-SQL era the
 * dropdown property stores the posted empty string as NULL (@see KenedoPropertyDropdown::
 * getDataFromRequest). Rows written BEFORE that carry '' — 47 on the dev store — and the first
 * save of such a question converts the value, which is exactly what the no-op-save spec flags:
 * an untouched Apply must leave the row byte-identical, and on these rows it could not.
 * Normalizing once here makes the stored data agree with what every future save writes.
 *
 * Idempotent by shape: the WHERE finds nothing on a second run.
 */

/** @var KenedoDatabase $db */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_questions', 'calendar_first_day')) {
	$db->setQuery("UPDATE `#__configbox_questions` SET `calendar_first_day` = NULL WHERE `calendar_first_day` = ''");
	$db->query();
}
