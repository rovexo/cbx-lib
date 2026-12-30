<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Account security: ConfigBox's own bookkeeping around the platform's sign-in factors.
 *
 * The factors themselves (authenticator apps, backup codes, passkeys) are the PLATFORM's - on Joomla
 * #__user_mfa and #__webauthn_credentials - and are not copied here. ConfigBox keeps only:
 *
 * 1. #__configbox_signin_security - per customer: when they said "not now" to the set-up prompt, and
 *    whether staff reset their factors (they are asked to set up again, the prompt cannot be skipped
 *    while the store requires a second step for their kind of account).
 * 2. #__configbox_signin_security_resets - the log of resets from the back office: whose, by whom,
 *    when, why, and what was removed (names of the factors, never a secret).
 * 3. #__configbox_signin_factor_use - when a factor was last used to sign in, for factors the platform
 *    keeps no date for (passkeys on Joomla). The factor id is stored hashed.
 *
 * Idempotent: guarded by tableExists.
 *
 * @see ConfigboxAccountSecurity
 * @see docs/technical/com_configbox_account_security.md
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_signin_security') == false) {
	$db->setQuery("
		CREATE TABLE `#__configbox_signin_security` (
			`user_id` INT UNSIGNED NOT NULL,
			`prompt_dismissed_at` DATETIME NULL DEFAULT NULL,
			`setup_requested_at` DATETIME NULL DEFAULT NULL,
			`updated_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`user_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_signin_security_resets') == false) {
	$db->setQuery("
		CREATE TABLE `#__configbox_signin_security_resets` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`user_id` INT UNSIGNED NOT NULL,
			`platform_user_id` VARCHAR(64) NOT NULL DEFAULT '',
			`reset_by_user_id` VARCHAR(64) NOT NULL DEFAULT '',
			`reset_by_name` VARCHAR(255) NOT NULL DEFAULT '',
			`reason` TEXT NULL,
			`removed` TEXT NULL,
			`created_at` DATETIME NOT NULL,
			PRIMARY KEY (`id`),
			KEY `user_id` (`user_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_signin_factor_use') == false) {
	$db->setQuery("
		CREATE TABLE `#__configbox_signin_factor_use` (
			`platform_user_id` VARCHAR(64) NOT NULL,
			`factor_hash` CHAR(64) NOT NULL,
			`last_used_at` DATETIME NULL DEFAULT NULL,
			`created_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`platform_user_id`, `factor_hash`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}
