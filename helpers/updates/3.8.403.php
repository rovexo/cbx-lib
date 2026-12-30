<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.403 - #__configbox_consent_log: each time a customer's newsletter consent changes (0 to 1 or 1 to 0), when, from
 * which form (or the back office, the API), and the exact words the form showed (ConfigboxConsentLog). CBX sends no
 * newsletters itself; the store does, and this is its proof of consent.
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_consent_log') == false) {
	$db->setQuery("
		CREATE TABLE `#__configbox_consent_log` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`customer_id` INT UNSIGNED NOT NULL,
			`consent_kind` VARCHAR(32) NOT NULL DEFAULT 'newsletter',
			`value` TINYINT UNSIGNED NOT NULL DEFAULT 0,
			`changed_at` DATETIME NOT NULL,
			`source` VARCHAR(32) NOT NULL DEFAULT '',
			`wording` TEXT NULL,
			`language_tag` VARCHAR(10) NOT NULL DEFAULT '',
			PRIMARY KEY (`id`),
			KEY `customer` (`customer_id`, `consent_kind`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}
