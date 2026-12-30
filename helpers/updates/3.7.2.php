<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * The chat advisor's diagnostic journal: conversations and their turns.
 *
 * The flat custom_chatadvisor.log stays as the grep-able stream; these tables are what the admin
 * UI lists and filters, what the lessons-learned analysis reads and annotates, and what a future
 * analysis agent reads through the MCP server (both tables are type-system entities). The
 * `reference` is the conversation's public id (CADV-…), made for OTHER logs to point at.
 *
 * No FK to products or cart positions on purpose: the journal is an observation record and must
 * survive catalog and cart cleanups. Turns cascade with their conversation.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_conversations') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_conversations` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`reference` VARCHAR(32) NOT NULL,
		`product_id` INT UNSIGNED NULL DEFAULT NULL,
		`cart_position_id` INT UNSIGNED NULL DEFAULT NULL,
		`user_id` INT UNSIGNED NULL DEFAULT NULL,
		`page_url` VARCHAR(1024) NOT NULL DEFAULT '',
		`persona` VARCHAR(20) NOT NULL DEFAULT '',
		`model` VARCHAR(64) NOT NULL DEFAULT '',
		`turn_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`tokens_in` INT UNSIGNED NOT NULL DEFAULT 0,
		`tokens_out` INT UNSIGNED NOT NULL DEFAULT 0,
		`selection_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`refusal_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`wish_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`error_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`added_to_cart` VARCHAR(1) NOT NULL DEFAULT '0',
		`lessons_learned` MEDIUMTEXT NULL,
		`lessons_learned_at` DATETIME NULL DEFAULT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		`updated_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `reference` (`reference`),
		KEY `product_id` (`product_id`),
		KEY `updated_at` (`updated_at`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_turns') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_turns` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`conversation_id` INT UNSIGNED NOT NULL,
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		`visitor_message` MEDIUMTEXT NULL,
		`reply` MEDIUMTEXT NULL,
		`rounds` MEDIUMTEXT NULL,
		`actions` MEDIUMTEXT NULL,
		`wishes` MEDIUMTEXT NULL,
		`selections_before` MEDIUMTEXT NULL,
		`selections_after` MEDIUMTEXT NULL,
		`tokens_in` INT UNSIGNED NOT NULL DEFAULT 0,
		`tokens_out` INT UNSIGNED NOT NULL DEFAULT 0,
		`duration_ms` INT UNSIGNED NOT NULL DEFAULT 0,
		`error` TEXT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `conversation_id` (`conversation_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_chat_turns', 'conversation_id') == '') {
	$db->setQuery("
	ALTER TABLE `#__configbox_chat_turns`
	ADD FOREIGN KEY (`conversation_id`) REFERENCES `#__configbox_chat_conversations` (`id`) ON DELETE CASCADE");
	$db->query();
}
