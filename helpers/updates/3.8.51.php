<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * The review of a conversation as data.
 *
 * `lessons_learned` held the review as one block of prose. The analysis now also returns it sorted:
 * a short summary and the findings, each filed under the team that can act on it - the stakeholders
 * of the recommendation backlog. That structure goes into `lessons_structured` as JSON
 * (ConfigboxChatAdvisorHelper::normalizeStructuredLessons() describes it); `lessons_learned` keeps
 * a plain-text rendering of the same review, so the search, the reconciler and the export read on.
 *
 * Conversations analysed before this stay as they are: the column is NULL for them and the screens
 * show their prose. Nothing is re-analysed here.
 */

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_conversations')
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', 'lessons_structured') == false) {

	$db = KenedoPlatform::getDb();
	$db->setQuery("ALTER TABLE `#__configbox_chat_conversations`
		ADD COLUMN `lessons_structured` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `lessons_learned`");
	$db->query();

}
