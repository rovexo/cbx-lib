<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.530 - the product builder on the storefront (docs/internal/specs/com_configbox_storefront_builder_proposal.md):
 *
 *   #__cbx_builder_draft  what the builder added and nobody released yet. The records themselves are not published;
 *                         this table tells them from those the store switched off itself (ConfigboxDraftVisibility).
 *   #__cbx_builder_link   the one-time links that open the builder on the storefront from the back office. Only a
 *                         hash of the link's secret is kept (ConfigboxBuilderSession).
 *
 *   #__cbx_builder_working_copy  a hidden copy of a public product, and which of its records stands for which of the
 *                         product's, so that releasing it writes the changes back under the product's own ids
 *                         (ConfigboxBuilderWorkingCopy).
 *   product_import_jobs.is_hidden  an import that stays hidden as work in progress of the builder.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_builder_draft') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_builder_draft` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`entity` VARCHAR(32) NOT NULL,
			`record_id` INT UNSIGNED NOT NULL,
			`product_id` INT UNSIGNED NULL DEFAULT NULL,
			`conversation_id` INT UNSIGNED NULL DEFAULT NULL,
			`created_by` INT UNSIGNED NOT NULL DEFAULT 0,
			`created_at` DATETIME NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_builder_draft_record` (`entity`, `record_id`),
			KEY `idx_builder_draft_product` (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_builder_link') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_builder_link` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`token_hash` CHAR(64) NOT NULL,
			`user_id` INT UNSIGNED NOT NULL,
			`product_id` INT UNSIGNED NULL DEFAULT NULL,
			`created_at` DATETIME NOT NULL,
			`expires_at` DATETIME NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_builder_link_token` (`token_hash`),
			KEY `idx_builder_link_expiry` (`expires_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_builder_working_copy') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_builder_working_copy` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`product_id` INT UNSIGNED NOT NULL,
			`copy_product_id` INT UNSIGNED NOT NULL,
			`record_map` LONGTEXT NOT NULL,
			`segments` LONGTEXT NOT NULL,
			`fingerprint` CHAR(64) NOT NULL,
			`record_hashes` LONGTEXT NOT NULL,
			`created_by` INT UNSIGNED NOT NULL DEFAULT 0,
			`created_at` DATETIME NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_builder_copy_product` (`product_id`),
			UNIQUE KEY `uniq_builder_copy_copy` (`copy_product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_product_import_jobs', 'is_hidden') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_product_import_jobs` ADD `is_hidden` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `reassign_ids`");
	$db->query();
}
