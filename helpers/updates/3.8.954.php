<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * Invitations of people who work for the store: they carry roles (StaffInvitations). Kept apart from the invitations
 * of customers, which people with the right for customers read and send.
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_staff_invitation') == false) {
	$db->setQuery("CREATE TABLE `#__cbx_staff_invitation` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`email` VARCHAR(255) NOT NULL,
		`first_name` VARCHAR(120) NOT NULL DEFAULT '',
		`last_name` VARCHAR(120) NOT NULL DEFAULT '',
		`language_tag` VARCHAR(10) NOT NULL DEFAULT '',
		`role_ids` TEXT NOT NULL,
		`note` TEXT NULL,
		`invited_by_id` INT UNSIGNED NOT NULL DEFAULT 0,
		`invited_by_name` VARCHAR(255) NOT NULL DEFAULT '',
		`status` VARCHAR(16) NOT NULL DEFAULT 'sent',
		`token_hash` CHAR(64) NULL DEFAULT NULL,
		`expires_at` DATETIME NULL DEFAULT NULL,
		`sent_at` DATETIME NULL DEFAULT NULL,
		`accepted_at` DATETIME NULL DEFAULT NULL,
		`withdrawn_at` DATETIME NULL DEFAULT NULL,
		`account_id` INT UNSIGNED NULL DEFAULT NULL,
		`created_at` DATETIME NOT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uniq_token_hash` (`token_hash`),
		KEY `idx_email` (`email`),
		KEY `idx_account` (`account_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}
