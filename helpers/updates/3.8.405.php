<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.405 - the EU VAT rate table (ConfigboxEuVatRates).
 *
 *  - #__cbx_eu_vat_rate: the rate of each member state per category (standard, reduced, reduced_low, super_reduced,
 *    zero, parking) with the day it takes effect (valid_from - a later row schedules a change). is_seed = 1 for a row
 *    shipped with ConfigBox (a later migration may bring it up to date), 0 once the store changed it.
 *  - #__configbox_tax_classes.eu_rate_category: which category a class charges in the EU. NULL - every existing class -
 *    does not use the table; its rates stay exactly as entered.
 *  - Seeded from helpers/data/eu_vat_rates.php (sources and their dates in that file).
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_eu_vat_rate') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_eu_vat_rate` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`country_code` CHAR(2) NOT NULL,
			`category` VARCHAR(16) NOT NULL,
			`rate` DECIMAL(6,3) UNSIGNED NOT NULL,
			`valid_from` DATE NOT NULL,
			`note` VARCHAR(255) NULL DEFAULT NULL,
			`source` VARCHAR(255) NULL DEFAULT NULL,
			`is_seed` TINYINT UNSIGNED NOT NULL DEFAULT '0',
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_country_category_from` (`country_code`, `category`, `valid_from`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_tax_classes', 'eu_rate_category') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_tax_classes` ADD `eu_rate_category` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
	$db->query();
}

$seed = require(__DIR__.'/../data/eu_vat_rates.php');
ConfigboxEuVatRates::seed($seed['rates'], $seed['source']);

ConfigboxCacheHelper::purgeCache();
