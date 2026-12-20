<?php
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.365 - e-mails for Commerce orders, and a link instead of a password in the registration mail.
 *
 * #__cbx_order_mail - one row per order and mail (ConfigboxCommerce2OrderMail): which of the order's
 *   mails went out, to whom, when, and how often it was sent again. The UNIQUE (order_id, kind) is the
 *   once-only claim: the confirm and the webhook of one payment cannot both send it. Orders that exist
 *   get no rows - nothing is sent for them afterwards.
 *
 * #__cbx_password_setup - the link the registration mail carries (ConfigboxPasswordSetup): the
 *   SHA-256 of a random token, the account, until when it works and when it was used. The mail used
 *   to carry the password itself.
 *
 * The switches of the order mails are not written here: a switch nobody set reads as on, for new
 * and for existing shops.
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-18 - 3.8.365 is SD-E1's.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_order_mail') == false) {

	$db->setQuery("
		CREATE TABLE `#__cbx_order_mail` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`order_id` int unsigned NOT NULL,
			`kind` varchar(32) NOT NULL,
			`recipient` varchar(255) NOT NULL DEFAULT '',
			`status` varchar(16) NOT NULL DEFAULT 'sending',
			`note` varchar(255) NOT NULL DEFAULT '',
			`created_at` datetime NOT NULL,
			`sent_at` datetime DEFAULT NULL,
			`resent_count` int unsigned NOT NULL DEFAULT 0,
			`resent_at` datetime DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `order_kind` (`order_id`, `kind`),
			CONSTRAINT `#__cbx_order_mail_order` FOREIGN KEY (`order_id`) REFERENCES `#__cbx_order` (`id`) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_password_setup') == false) {

	$db->setQuery("
		CREATE TABLE `#__cbx_password_setup` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`user_id` int unsigned NOT NULL,
			`token_hash` char(64) NOT NULL,
			`created_at` datetime NOT NULL,
			`expires_at` datetime NOT NULL,
			`used_at` datetime DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `token_hash` (`token_hash`),
			KEY `user_id` (`user_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}
