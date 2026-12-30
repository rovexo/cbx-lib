<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.410 - Invoices of Commerce orders (compliance wave, package E).
 *
 * 1. #__cbx_invoice: one invoice per Commerce order (ConfigboxCommerceInvoice). Numbered in the same series as the
 *    classic invoices (prefix + serial, unique together across both tables - ConfigboxCommerceInvoice::nextSerial()).
 *    No foreign key to the order on purpose: an invoice is a tax record and stays when an order is deleted.
 *
 * 2. #__configbox_config_invoicing: the new settings of the Invoicing group (storeExternally): when a Commerce order
 *    gets its invoice, the e-invoice format, whether customers can download the XML, the Peppol participant ID.
 *    A running store issues Commerce invoices by hand (the button on the order) - nothing changes for it overnight;
 *    a new store issues them when the order is paid. A store counts as running once post_install_done is set.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_invoice') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_invoice` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`order_id` INT UNSIGNED NOT NULL,
		`number_prefix` VARCHAR(10) NOT NULL DEFAULT '',
		`number_serial` INT UNSIGNED NOT NULL,
		`invoice_number` VARCHAR(64) NOT NULL,
		`issued_at` DATETIME NOT NULL COMMENT 'UTC',
		`supply_date` DATE NULL DEFAULT NULL,
		`issued_by` INT UNSIGNED NOT NULL DEFAULT 0,
		`currency` CHAR(3) NOT NULL DEFAULT '',
		`total_net` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`total_tax` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`total_gross` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`file` VARCHAR(190) NOT NULL DEFAULT '',
		`einvoice_format` VARCHAR(32) NULL DEFAULT NULL,
		`einvoice_file` VARCHAR(190) NULL DEFAULT NULL,
		`emailed_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uq_invoice_order` (`order_id`),
		UNIQUE KEY `uq_invoice_number` (`number_prefix`, `number_serial`),
		KEY `idx_invoice_issued` (`issued_at`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_invoicing') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_config_invoicing` (
		`config_id` INT UNSIGNED NOT NULL,
		`commerce_invoice_mode` VARCHAR(16) NULL DEFAULT 'paid',
		`einvoice_format` VARCHAR(32) NULL DEFAULT '',
		`einvoice_customer_download` VARCHAR(1) NULL DEFAULT '1',
		`peppol_participant_id` VARCHAR(64) NULL DEFAULT '',
		PRIMARY KEY (`config_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

$isExistingStore = (ConfigboxSystemVars::getVar('post_install_done') == '1');

$db->setQuery("SELECT `id` FROM `#__configbox_config`");
foreach ((array) $db->loadResultList() as $configId) {
	$db->setQuery("SELECT COUNT(*) FROM `#__configbox_config_invoicing` WHERE `config_id` = ".(int) $configId);
	if ((int) $db->loadResult() === 0) {
		$db->setQuery("INSERT INTO `#__configbox_config_invoicing` (`config_id`, `commerce_invoice_mode`) VALUES (".(int) $configId.", '".($isExistingStore ? 'manual' : 'paid')."')");
		$db->query();
	}
}

if (class_exists('CbSettings')) {
	CbSettings::reload();
}
