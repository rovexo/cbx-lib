<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.402 - the right of withdrawal (EU Directive 2023/2673, ConfigboxWithdrawal):
 *
 *   #__cbx_order_withdrawal          a consumer's declaration that they withdraw from an order, made with the button in
 *                                    the customer area: when, by whom, their words, and whether the confirmation went out
 *   #__configbox_products.made_to_spec   whether the product is made to the customer's specification (no right of
 *                                    withdrawal, Art. 16(c) CRD): 1 yes, 0 no, 2 the store's default (made_to_spec_default)
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_order_withdrawal') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_order_withdrawal` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`order_id` INT UNSIGNED NOT NULL,
			`party_id` INT UNSIGNED NULL DEFAULT NULL,
			`declared_at` DATETIME NOT NULL,
			`statement` TEXT NULL,
			`email` VARCHAR(255) NOT NULL DEFAULT '',
			`language_tag` VARCHAR(10) NOT NULL DEFAULT '',
			`confirmation_sent` TINYINT UNSIGNED NOT NULL DEFAULT 0,
			`store_notified` TINYINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'made_to_spec') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_products` ADD `made_to_spec` TINYINT UNSIGNED NOT NULL DEFAULT 2");
	$db->query();
}
