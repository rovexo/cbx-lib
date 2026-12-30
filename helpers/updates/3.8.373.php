<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.373 - a conversation's review is tried a limited number of times (ConfigboxChatReviewAttemptsHelper).
 *
 * #__configbox_chat_conversations:
 *   review_attempts      failed attempts since the last turn
 *   review_failed_at     the last failure (UTC)
 *   review_error         why, a short code
 *   review_error_detail  e.g. the provider and its HTTP status
 *
 * Every conversation starts with 0 attempts, also one that failed often before: the review has more room now, so each gets
 * a fair try. Guarded; can run again.
 *
 * (Numbered against every branch on 2026-12-19.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_conversations')) {

	$columns = array(
		'review_attempts'     => "INT UNSIGNED NOT NULL DEFAULT 0",
		'review_failed_at'    => "DATETIME NULL DEFAULT NULL",
		'review_error'        => "VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
		'review_error_detail' => "VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
	);

	foreach ($columns as $name => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', $name) == false) {
			$db->setQuery("ALTER TABLE `#__configbox_chat_conversations` ADD `".$name."` ".$definition);
			$db->query();
		}
	}
}
