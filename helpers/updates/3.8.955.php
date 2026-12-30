<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * When somebody lost their passkey or authenticator app:
 *
 * 1. #__cbx_signin_help - a request for help at sign-in and the reset that answers it: who, since when, whether the
 *    device was stolen, and the one-time link to set the sign-in up again.
 * 2. #__cbx_password_change - when an account's password was last changed. Whoever answers a request is told when that
 *    was a short while ago.
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_signin_help') == false) {
	$db->setQuery("CREATE TABLE `#__cbx_signin_help` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`account_id` VARCHAR(64) NOT NULL,
		`customer_id` INT UNSIGNED NOT NULL DEFAULT 0,
		`status` VARCHAR(16) NOT NULL DEFAULT 'asked',
		`stolen` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
		`asked_at` DATETIME NULL DEFAULT NULL,
		`reset_by_name` VARCHAR(255) NOT NULL DEFAULT '',
		`reset_at` DATETIME NULL DEFAULT NULL,
		`token_hash` CHAR(64) NULL DEFAULT NULL,
		`expires_at` DATETIME NULL DEFAULT NULL,
		`finished_at` DATETIME NULL DEFAULT NULL,
		`created_at` DATETIME NOT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uniq_token_hash` (`token_hash`),
		KEY `idx_account_status` (`account_id`, `status`),
		KEY `idx_status` (`status`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_password_change') == false) {
	$db->setQuery("CREATE TABLE `#__cbx_password_change` (
		`account_id` VARCHAR(64) NOT NULL,
		`changed_at` DATETIME NOT NULL,
		PRIMARY KEY (`account_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}
