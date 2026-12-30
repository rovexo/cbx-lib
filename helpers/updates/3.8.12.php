<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.12 — the recommendation backlog learns to be worked by a TEAM.
 *
 * Until now the backlog assumed one person reading it: a recommendation had a status and one
 * status note, and that was the whole workflow. Two additions change that:
 *
 * - `assigned_to_id` / `assigned_to_name`: who on the shop team owns the item. The name is
 *   denormalized on purpose - platform user accounts can be deleted, and "who this was assigned
 *   to" should survive that the same way the evidence quotes survive conversation pruning.
 * - `#__configbox_chat_recommendation_notes`: a comment thread per recommendation, so the
 *   discussion ("waiting on the factory", "duplicate of the spec-sheet task") lives WITH the
 *   item instead of in some chat channel where the context dies. The single `status_note`
 *   stays what it was: the reason attached to a status change.
 *
 * (Numbered against every live branch on 2026-08-15 - 3.8.11 was the highest anywhere. Check
 * again at landing time; see 3.8.11's header for why that ritual exists.)
 *
 * @see ConfigboxChatOutreachHelper::assign()
 * @see ConfigboxChatOutreachHelper::addNote()
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_recommendations', 'assigned_to_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendations`
		ADD `assigned_to_id` INT UNSIGNED NULL DEFAULT NULL AFTER `status_source`,
		ADD `assigned_to_name` VARCHAR(255) NOT NULL DEFAULT '' AFTER `assigned_to_id`,
		ADD KEY `assigned_to_id` (`assigned_to_id`)");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_recommendation_notes') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_recommendation_notes` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`recommendation_id` INT UNSIGNED NOT NULL,
		`user_id` INT UNSIGNED NOT NULL DEFAULT 0,
		`user_name` VARCHAR(255) NOT NULL DEFAULT '',
		`note` TEXT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `recommendation_id` (`recommendation_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_chat_recommendation_notes', 'recommendation_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendation_notes`
		ADD FOREIGN KEY (`recommendation_id`) REFERENCES `#__configbox_chat_recommendations` (`id`) ON DELETE CASCADE");
	$db->query();
}
