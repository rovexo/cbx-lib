<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.471 - calendar questions: whether a date that is outside its limits by now stops the checkout.
 *
 *   calendar_blocks_checkout   1 = the cart cannot be ordered until the date is changed (also what NULL means),
 *                              0 = it can be ordered as it is
 *
 * On for every existing question. Guarded; can run again. (Numbered against every branch on 2026-12-22.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_questions') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_questions', 'calendar_blocks_checkout') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_questions` ADD `calendar_blocks_checkout` TINYINT UNSIGNED NULL DEFAULT 1");
	$db->query();
}
