<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Unfulfilled visitor requests join the chat advisor journal: things a visitor asked WITHIN the
 * advisor's role that it could not fulfil (detail questions beyond the product digest, actions it
 * cannot take such as navigating the configurator). Stored per turn as JSON, counted per
 * conversation for the journal list's filters, and fed to the lessons-learned analysis for a
 * value/feasibility assessment.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_turns', 'unfulfilled') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_turns` ADD `unfulfilled` MEDIUMTEXT NULL AFTER `wishes`");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', 'unfulfilled_count') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_conversations` ADD `unfulfilled_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `wish_count`");
	$db->query();
}
