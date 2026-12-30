<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * The lessons-learned analysis also reads the visitor's TONE and infers satisfaction - stored
 * separately from the prose so the journal can filter and colour by it. 'no-indication' is a
 * first-class value: most short, task-shaped conversations carry no tonal signal at all, and
 * inventing one would poison the corpus an analysis agent later reads.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', 'satisfaction') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_conversations` ADD `satisfaction` VARCHAR(20) NULL DEFAULT NULL AFTER `lessons_learned`");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', 'satisfaction_note') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_conversations` ADD `satisfaction_note` VARCHAR(500) NULL DEFAULT NULL AFTER `satisfaction`");
	$db->query();
}
