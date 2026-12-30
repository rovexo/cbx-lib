<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.560 - the back-office assistant says what it is doing right now (the live line of its panel):
 *
 *   chat_turns.activity_now  one sentence about the step a running turn is on ("Reading the store's settings"),
 *                            written before each model call and each tool call, read by the panel's poll
 *                            (ConfigboxAdminAssistantHelper::getTurnState()). NULL once nothing is running.
 *
 * Idempotent: the column is added only when it is missing.
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_turns', 'activity_now') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_turns` ADD `activity_now` VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
	$db->query();
}
