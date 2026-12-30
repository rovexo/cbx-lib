<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Invitations: the store invites a person to an account - an employee of a sales partner, somebody
 * of a direct customer company, or a single direct customer without a company.
 *
 * One row per invitation. The link in the invitation e-mail carries a random token; only its SHA-256
 * is kept here (`token_hash`), so nobody who reads the table can open an invitation. The token is
 * burnt (the hash set to NULL) when the invitation is accepted or withdrawn, and replaced when it is
 * sent again.
 *
 * `status` is what was last written: sent, opened, accepted, expired, withdrawn. An invitation whose
 * `expires_at` has passed counts as expired whether or not anybody wrote that down yet.
 *
 * @see ConfigboxInvitationHelper
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_invitation') == false) {

	$db->setQuery("CREATE TABLE `#__cbx_invitation` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`email` VARCHAR(255) NOT NULL,
		`first_name` VARCHAR(120) NULL DEFAULT NULL,
		`last_name` VARCHAR(120) NULL DEFAULT NULL,
		`language_tag` VARCHAR(10) NULL DEFAULT NULL,
		`kind` VARCHAR(20) NOT NULL DEFAULT 'direct_customer',
		`company_id` INT UNSIGNED NULL DEFAULT NULL,
		`role` VARCHAR(20) NULL DEFAULT NULL,
		`note` TEXT NULL,
		`invited_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
		`invited_by_name` VARCHAR(255) NULL DEFAULT NULL,
		`status` VARCHAR(16) NOT NULL DEFAULT 'sent',
		`token_hash` CHAR(64) NULL DEFAULT NULL,
		`expires_at` DATETIME NULL DEFAULT NULL,
		`sent_at` DATETIME NULL DEFAULT NULL,
		`opened_at` DATETIME NULL DEFAULT NULL,
		`accepted_at` DATETIME NULL DEFAULT NULL,
		`withdrawn_at` DATETIME NULL DEFAULT NULL,
		`resend_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`cb_user_id` INT UNSIGNED NULL DEFAULT NULL,
		`platform_user_id` INT UNSIGNED NULL DEFAULT NULL,
		`existing_account` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`password_by_host` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`created_at` DATETIME NOT NULL,
		`updated_at` DATETIME NOT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uniq_token_hash` (`token_hash`),
		KEY `idx_email` (`email`),
		KEY `idx_status` (`status`),
		KEY `idx_company` (`company_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}
