<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.375 - accounts made for visitors who order or request a quote without signing in (ConfigboxGuestAccount).
 *
 *   #__cbx_guest_account - one row per such account: when and from what it was made, the language of its e-mail,
 *     mail_sent_at (NULL: the access e-mail is still owed, it goes out once the order came in or the quote request
 *     is stored), confirmed_at (NULL: the person has not used a link or code from an e-mail yet) and password_mark (a
 *     fingerprint of the password the account was made with: while it is the same, the person has chosen none).
 *   #__cbx_password_setup - the link of such an account's e-mail has no end date (is_lasting): it works until the
 *     account has another password (password_mark) or another address (email_hash), or a newer link was made. One made
 *     for the signed-in person themselves (is_own_session) works for them only and proves nothing about the address.
 *
 * Accounts that exist get no row: they count as confirmed. Guarded; can run again.
 *
 * (Numbered against every branch on 2026-12-20.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_guest_account') == false) {

	$db->setQuery("
		CREATE TABLE `#__cbx_guest_account` (
			`user_id` int unsigned NOT NULL,
			`platform_user_id` varchar(64) NOT NULL,
			`source` varchar(16) NOT NULL DEFAULT '',
			`language_tag` varchar(16) NOT NULL DEFAULT '',
			`password_mark` char(64) NOT NULL DEFAULT '',
			`created_at` datetime NOT NULL,
			`mail_sent_at` datetime DEFAULT NULL,
			`confirmed_at` datetime DEFAULT NULL,
			PRIMARY KEY (`user_id`),
			KEY `platform_user_id` (`platform_user_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

foreach (array(
	'is_lasting'    => "tinyint unsigned NOT NULL DEFAULT 0 AFTER `expires_at`",
	'password_mark' => "char(64) NOT NULL DEFAULT '' AFTER `is_lasting`",
	'email_hash'    => "char(64) NOT NULL DEFAULT '' AFTER `password_mark`",
	'is_own_session' => "tinyint unsigned NOT NULL DEFAULT 0 AFTER `email_hash`",
) as $column => $definition) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_password_setup', $column) == false) {
		$db->setQuery("ALTER TABLE `#__cbx_password_setup` ADD COLUMN `".$column."` ".$definition);
		$db->query();
	}
}
