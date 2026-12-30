<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.460 - Legal and tax switches (package S, ConfigboxComplianceRules):
 *
 *  #__configbox_config
 *    eu_b2b_exemption          S2 "VAT-free sales to businesses in other EU countries" (with the VIES check). On for
 *                              every existing store: that is how they worked so far.
 *    tax_exemptions_enabled    S4 "Tax-exempt customers". On where the feature is in use today (an exemption is on
 *                              file), off elsewhere.
 *    oss_enabled               S3 "EU One-Stop Shop" - its own switch, so turning it off keeps oss_mode for switching
 *                              back on. On where oss_mode is set up.
 *    commerce_invoices_enabled S5 "Invoices for checkout orders" - keeps commerce_invoice_mode. On unless it was off.
 *    einvoices_enabled         S5a "E-invoices" - keeps einvoice_format. On where a format is chosen.
 *    buyer_types               "Who buys from you?" consumers | businesses | both (package P reads it)
 *    delivery_areas            "Where do you deliver?" comma list of domestic, eu, world
 *
 *  #__cbx_compliance_log       who confirmed the disclaimer, who turned off a feature the law requires for the store,
 *                              and when (kept as proof, never pruned)
 *
 * Idempotent: every column and the table are guarded; the data guesses run only in the block that adds the column.
 */

$db = KenedoPlatform::getDb();

$columns = array(
	'eu_b2b_exemption'          => "TINYINT UNSIGNED NOT NULL DEFAULT 1",
	'tax_exemptions_enabled'    => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
	'oss_enabled'               => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
	'commerce_invoices_enabled' => "TINYINT UNSIGNED NOT NULL DEFAULT 1",
	'einvoices_enabled'         => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
	'buyer_types'               => "VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'both'",
	'delivery_areas'            => "VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''",
);

$added = array();
foreach ($columns as $column => $definition) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', $column) == false) {
		$db->setQuery("ALTER TABLE `#__configbox_config` ADD `".$column."` ".$definition);
		$db->query();
		$added[$column] = true;
	}
}

// Tax exemptions: on where one is on file
if (!empty($added['tax_exemptions_enabled']) && ConfigboxUpdateHelper::tableExists('#__cbx_tax_exemption')) {
	$db->setQuery("SELECT COUNT(*) FROM `#__cbx_tax_exemption`");
	if ((int) $db->loadResult() > 0) {
		$db->setQuery("UPDATE `#__configbox_config` SET `tax_exemptions_enabled` = 1");
		$db->query();
	}
}

// OSS: on where it is set up
if (!empty($added['oss_enabled']) && ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'oss_mode')) {
	$db->setQuery("UPDATE `#__configbox_config` SET `oss_enabled` = 1 WHERE `oss_mode` IN ('threshold', 'registered')");
	$db->query();
}

// Invoices and e-invoices: from the modes in the side table
if (ConfigboxUpdateHelper::tableExists('#__configbox_config_invoicing')) {
	if (!empty($added['commerce_invoices_enabled']) && ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_invoicing', 'commerce_invoice_mode')) {
		$db->setQuery("SELECT `commerce_invoice_mode` FROM `#__configbox_config_invoicing` WHERE `config_id` = 1");
		if ((string) $db->loadResult() === 'off') {
			$db->setQuery("UPDATE `#__configbox_config` SET `commerce_invoices_enabled` = 0");
			$db->query();
		}
	}
	if (!empty($added['einvoices_enabled']) && ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_invoicing', 'einvoice_format')) {
		$db->setQuery("SELECT `einvoice_format` FROM `#__configbox_config_invoicing` WHERE `config_id` = 1");
		if (trim((string) $db->loadResult()) !== '') {
			$db->setQuery("UPDATE `#__configbox_config` SET `einvoices_enabled` = 1");
			$db->query();
		}
	}
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_compliance_log') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_compliance_log` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`created_at` DATETIME NOT NULL,
			`action` VARCHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
			`feature` VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
			`country` VARCHAR(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
			`user_id` INT UNSIGNED NULL DEFAULT NULL,
			`user_name` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
			`note` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			KEY `action_created` (`action`, `created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}
