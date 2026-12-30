<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.407 - tax-exempt customers (ConfigboxTaxExemption).
 *
 *  - #__cbx_tax_exemption: an exemption of a customer (#__configbox_users) or of a customer group (#__configbox_groups):
 *    certificate number, type, reason, issuing state or province, valid from / until, scope (which taxes: all or the
 *    second tax only; which countries and states/provinces - empty for all). Set by the store only.
 *  - #__cbx_quote, #__cbx_order, #__cbcheckout_order_records: the exemption a document was made with and the
 *    certificate number as it was then (tax_exemption_id, tax_exemption_ref).
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_tax_exemption') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_tax_exemption` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`customer_id` INT UNSIGNED NULL DEFAULT NULL,
			`group_id` INT UNSIGNED NULL DEFAULT NULL,
			`certificate_number` VARCHAR(128) NOT NULL DEFAULT '',
			`exemption_type` VARCHAR(32) NOT NULL DEFAULT 'resale',
			`reason` VARCHAR(255) NULL DEFAULT NULL,
			`issuing_region` VARCHAR(64) NULL DEFAULT NULL,
			`valid_from` DATE NULL DEFAULT NULL,
			`expires_on` DATE NULL DEFAULT NULL,
			`scope_taxes` VARCHAR(16) NOT NULL DEFAULT 'all',
			`scope_countries` VARCHAR(255) NULL DEFAULT NULL,
			`scope_states` VARCHAR(255) NULL DEFAULT NULL,
			`published` TINYINT UNSIGNED NOT NULL DEFAULT '1',
			`note` TEXT NULL,
			`created_at` DATETIME NULL DEFAULT NULL,
			`updated_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			KEY `idx_customer` (`customer_id`),
			KEY `idx_group` (`group_id`),
			KEY `idx_expires` (`expires_on`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::getFkConstraintName('#__cbx_tax_exemption', 'customer_id') == '') {
	$db->setQuery("ALTER TABLE `#__cbx_tax_exemption` ADD FOREIGN KEY (`customer_id`) REFERENCES `#__configbox_users` (`id`) ON DELETE CASCADE");
	$db->query();
}

if (ConfigboxUpdateHelper::getFkConstraintName('#__cbx_tax_exemption', 'group_id') == '') {
	$db->setQuery("ALTER TABLE `#__cbx_tax_exemption` ADD FOREIGN KEY (`group_id`) REFERENCES `#__configbox_groups` (`id`) ON DELETE CASCADE");
	$db->query();
}

foreach (array('#__cbx_quote', '#__cbx_order', '#__cbcheckout_order_records') as $table) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		continue;
	}
	if (ConfigboxUpdateHelper::tableFieldExists($table, 'tax_exemption_id') == false) {
		$db->setQuery("ALTER TABLE `".$table."`
			ADD `tax_exemption_id` INT UNSIGNED NULL DEFAULT NULL,
			ADD `tax_exemption_ref` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
		$db->query();
	}
}

ConfigboxCacheHelper::purgeCache();
