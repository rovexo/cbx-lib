<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Account security: ConfigBox's own factor store, for the platforms that have no store a storefront
 * customer's sign-in factors could live in (WordPress, Magento 2 - its two-factor module is for admin
 * users only -, standalone). Joomla keeps using its own (#__user_mfa, #__webauthn_credentials); on
 * Joomla this table stays empty.
 *
 * #__configbox_signin_factors - one row per factor of a platform user:
 *   kind            authenticator | backup_codes | passkey
 *   secret          authenticator: the TOTP secret, encrypted (ConfigboxSecretStore, "enc:v1:...");
 *                   backup_codes: JSON list of keyed hashes, '' for a used code;
 *                   passkey: the PUBLIC key as PEM
 *   credential_id   passkey: base64url; credential_hash its SHA-256 (hex), unique
 *   sign_count      passkey: the authenticator's signature counter
 *   last_step       authenticator: the TOTP time step of the last accepted code (each code counts once)
 *
 * Idempotent: guarded by tableExists.
 *
 * @see ConfigboxSignInFactorStore
 * @see docs/technical/com_configbox_account_security.md
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_signin_factors') == false) {
	$db->setQuery("
		CREATE TABLE `#__configbox_signin_factors` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`platform_user_id` VARCHAR(64) NOT NULL,
			`kind` VARCHAR(20) NOT NULL,
			`title` VARCHAR(190) NOT NULL DEFAULT '',
			`secret` TEXT NULL DEFAULT NULL,
			`credential_id` VARCHAR(1400) NULL DEFAULT NULL,
			`credential_hash` CHAR(64) NULL DEFAULT NULL,
			`sign_count` INT UNSIGNED NOT NULL DEFAULT 0,
			`last_step` BIGINT NOT NULL DEFAULT 0,
			`created_at` DATETIME NOT NULL,
			`last_used_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			KEY `platform_user_id` (`platform_user_id`),
			UNIQUE KEY `credential_hash` (`credential_hash`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}
