<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.385 - the VAT ID check to the VIES standard (ConfigboxVatIdValidation):
 *
 *  - #__cbx_vat_id_check: every check that was made, with its answer - the cache (a valid answer is used again for
 *    `vat_id_check_days`) and the proof a store keeps: VIES's consultation number and the date.
 *  - #__cbx_address: the check that belongs to the address's VAT ID (the tax_id_validation_* columns of 3.6.0 were
 *    never written until now) and the name VIES has on record for it.
 *  - #__cbx_quote, #__cbx_order, #__cbcheckout_order_records: the check a document was made with - status,
 *    consultation number, date - and whether its VAT ID could not be verified (vat_id_not_verified: the document
 *    would have been VAT-free, the VAT ID was not confirmed). Status 'unavailable' queues a re-check.
 *  - #__configbox_config: vat_id_unverified_policy ('charge' | 'accept') and vat_id_check_days (30).
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21: 3.8.385 - 3.8.389 are this package's.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_vat_id_check') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_vat_id_check` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`vat_id` VARCHAR(32) NOT NULL,
			`country_code` CHAR(2) NOT NULL DEFAULT '',
			`provider` VARCHAR(32) NOT NULL DEFAULT '',
			`status` VARCHAR(16) NOT NULL,
			`error_code` VARCHAR(64) NULL,
			`request_identifier` VARCHAR(64) NULL,
			`requester_vat_id` VARCHAR(32) NULL,
			`trader_name` VARCHAR(255) NULL,
			`trader_address` TEXT NULL,
			`context` VARCHAR(32) NULL,
			`checked_at` DATETIME NOT NULL,
			PRIMARY KEY (`id`),
			KEY `idx_vat_id_checked` (`vat_id`, `checked_at`),
			KEY `idx_checked_at` (`checked_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_address')) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_address', 'tax_id_validation_check_id') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_address`
			ADD `tax_id_validation_check_id` INT UNSIGNED NULL AFTER `tax_id_validation_ref`,
			ADD `tax_id_validation_name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER `tax_id_validation_check_id`");
		$db->query();
	}

	if (ConfigboxUpdateHelper::getFkConstraintName('#__cbx_address', 'tax_id_validation_check_id') == '') {
		$db->setQuery("ALTER TABLE `#__cbx_address` ADD FOREIGN KEY (`tax_id_validation_check_id`) REFERENCES `#__cbx_vat_id_check` (`id`) ON DELETE SET NULL");
		$db->query();
	}

}

foreach (array('#__cbx_quote', '#__cbx_order', '#__cbcheckout_order_records') as $table) {

	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		continue;
	}

	if (ConfigboxUpdateHelper::tableFieldExists($table, 'vat_id_check_status') == false) {
		$db->setQuery("ALTER TABLE `".$table."`
			ADD `vat_id_check_id` INT UNSIGNED NULL,
			ADD `vat_id_check_status` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
			ADD `vat_id_check_ref` VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
			ADD `vat_id_checked_at` DATETIME NULL,
			ADD `vat_id_not_verified` TINYINT UNSIGNED NOT NULL DEFAULT '0'");
		$db->query();
	}

	if (ConfigboxUpdateHelper::keyExists($table, 'idx_vat_id_check_status') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD KEY `idx_vat_id_check_status` (`vat_id_check_status`)");
		$db->query();
	}

	if (ConfigboxUpdateHelper::getFkConstraintName($table, 'vat_id_check_id') == '') {
		$db->setQuery("ALTER TABLE `".$table."` ADD FOREIGN KEY (`vat_id_check_id`) REFERENCES `#__cbx_vat_id_check` (`id`) ON DELETE SET NULL");
		$db->query();
	}

}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'vat_id_unverified_policy') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `vat_id_unverified_policy` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'charge'");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'vat_id_check_days') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `vat_id_check_days` INT UNSIGNED NOT NULL DEFAULT '30'");
	$db->query();
}
