<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Corpus-level insights over the chat journal: one report, many findings.
 *
 * The per-conversation lessons (3.7.2) answer "what happened here". These tables answer the
 * question a shop owner actually has - "what should we DO about it": which products are explained
 * badly, which legitimate visitor requests we keep failing, what looks like a bug, which API/tool
 * features would pay off, and which visitors left unhappy. One row per finding, each with its
 * effect/effort weighting and the conversations that evidence it, so the report is sortable and
 * every claim is clickable back to the raw material.
 *
 * A report is a snapshot: generating a new one never rewrites an old one, so a team can see how
 * the picture moved after they fixed something.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_insight_reports') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_insight_reports` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`created_at` DATETIME NULL DEFAULT NULL,
		`model` VARCHAR(64) NOT NULL DEFAULT '',
		`scope_days` INT UNSIGNED NOT NULL DEFAULT 0,
		`product_id` INT UNSIGNED NULL DEFAULT NULL,
		`exclude_rude` VARCHAR(1) NOT NULL DEFAULT '1',
		`conversations_read` INT UNSIGNED NOT NULL DEFAULT 0,
		`tokens_in` INT UNSIGNED NOT NULL DEFAULT 0,
		`tokens_out` INT UNSIGNED NOT NULL DEFAULT 0,
		`summary` MEDIUMTEXT NULL,
		PRIMARY KEY (`id`),
		KEY `created_at` (`created_at`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_insight_items') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_insight_items` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`report_id` INT UNSIGNED NOT NULL,
		`section` VARCHAR(32) NOT NULL,
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		`title` VARCHAR(255) NOT NULL DEFAULT '',
		`body` MEDIUMTEXT NULL,
		`product_id` INT UNSIGNED NULL DEFAULT NULL,
		`effect` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`effort` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`ratio` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
		`severity` VARCHAR(20) NULL DEFAULT NULL,
		`tag` VARCHAR(32) NULL DEFAULT NULL,
		`conversation_refs` VARCHAR(1024) NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `report_id` (`report_id`),
		KEY `section` (`section`),
		KEY `ratio` (`ratio`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_chat_insight_items', 'report_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_chat_insight_items`
		ADD FOREIGN KEY (`report_id`) REFERENCES `#__configbox_chat_insight_reports` (`id`) ON DELETE CASCADE");
	$db->query();
}

// The analysis runs on its own model choice: the reports are few and their quality matters more
// than their cost, so a shop may well chat on a small model and analyse on a large one.
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_analysis_model') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config_ai` ADD `ai_analysis_model` VARCHAR(64) NULL DEFAULT 'claude-sonnet-5' AFTER `ai_model`");
	$db->query();
}
