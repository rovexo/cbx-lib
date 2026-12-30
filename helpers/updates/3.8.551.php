<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Sign-in lock per account: wrong passwords are counted per account, and an account that had too many
 * within a while is locked for a while (ConfigboxSignInLockout).
 *
 * #__configbox_signin_lockouts - one row per account that had wrong passwords lately. `subject` is
 * `account:<platform user id>` for an account, `login:<hash>` for what was typed when there is no
 * account by it (an unknown address is counted and locked the same way, so the answer does not tell
 * whether an account exists; the address itself is not kept). Times are UTC.
 *
 * The settings (how many wrong passwords, within how long, locked for how long) are system variables
 * and need no schema.
 *
 * Idempotent: guarded by tableExists.
 *
 * @see ConfigboxSignInLockout
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_signin_lockouts') == false) {
	$db->setQuery("
		CREATE TABLE `#__configbox_signin_lockouts` (
			`subject` VARCHAR(80) NOT NULL,
			`platform_user_id` VARCHAR(64) NOT NULL DEFAULT '',
			`failures` INT UNSIGNED NOT NULL DEFAULT 0,
			`first_failure_at` DATETIME NULL DEFAULT NULL,
			`last_failure_at` DATETIME NULL DEFAULT NULL,
			`locked_at` DATETIME NULL DEFAULT NULL,
			`locked_until` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`subject`),
			KEY `platform_user_id` (`platform_user_id`),
			KEY `last_failure_at` (`last_failure_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}
