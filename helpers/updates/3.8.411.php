<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.411 - Refunded orders, the store's own credit notes, partial tax reversals (compliance wave, package E).
 *
 * 1. #__cbx_order_refund: a refund the store recorded on an order (ConfigboxOrderRefund) - when, the amounts (gross,
 *    net, tax), the note the customer sees, the store's reference, and the credit note PDF the store uploaded (stored
 *    privately under <customer data>/private/credit_notes). An order can have several (a part now, a part later).
 *    CBX moves no money - this records what the store did elsewhere. No foreign key to the order: a tax record.
 *
 * 2. #__cbx_order_refund_line: which order lines a refund covers and how many of each, with the net, the tax and the
 *    rate of that share - the admin ticks lines (Martin's decision), the amounts follow from the frozen order.
 *
 * 3. #__cbx_tax_reversal: tax taken back on a date for the VAT returns, per rate - a partial reversal of an order
 *    (ConfigboxTaxReport::markReversed() with taxes). The OSS return reports it as a correction in the quarter of the
 *    date. A whole cancellation keeps using the order's tax_reversed_at.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_order_refund') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_order_refund` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`order_type` VARCHAR(16) NOT NULL DEFAULT 'order',
		`order_id` INT UNSIGNED NOT NULL,
		`refunded_on` DATE NOT NULL,
		`amount` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`net` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`tax` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`currency` CHAR(3) NOT NULL DEFAULT '',
		`is_full` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`note` TEXT NULL,
		`reference` VARCHAR(255) NULL DEFAULT NULL,
		`marked_by` INT UNSIGNED NOT NULL DEFAULT 0,
		`marked_at` DATETIME NOT NULL COMMENT 'UTC',
		`updated_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC',
		`credit_note_file` VARCHAR(190) NULL DEFAULT NULL,
		`credit_note_name` VARCHAR(255) NULL DEFAULT NULL,
		`credit_note_uploaded_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC',
		`credit_note_uploaded_by` INT UNSIGNED NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `idx_refund_order` (`order_type`, `order_id`),
		KEY `idx_refund_on` (`refunded_on`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_order_refund_line') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_order_refund_line` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`refund_id` INT UNSIGNED NOT NULL,
		`line_id` INT UNSIGNED NOT NULL,
		`quantity` INT UNSIGNED NOT NULL DEFAULT 0,
		`net` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`tax` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`rate` DECIMAL(7,4) NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`),
		KEY `idx_refund_line_refund` (`refund_id`),
		KEY `idx_refund_line_line` (`line_id`),
		FOREIGN KEY (`refund_id`) REFERENCES `#__cbx_order_refund` (`id`) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_tax_reversal') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_tax_reversal` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`doc_type` VARCHAR(16) NOT NULL DEFAULT 'order',
		`order_id` INT UNSIGNED NOT NULL,
		`reversed_at` DATETIME NOT NULL COMMENT 'UTC',
		`rate` DECIMAL(7,4) NOT NULL DEFAULT 0,
		`taxable` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`tax` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`source` VARCHAR(32) NOT NULL DEFAULT '',
		`source_id` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`),
		KEY `idx_tax_reversal_doc` (`doc_type`, `order_id`),
		KEY `idx_tax_reversal_at` (`reversed_at`),
		KEY `idx_tax_reversal_source` (`source`, `source_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}
