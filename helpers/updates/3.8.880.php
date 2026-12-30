<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.880 - carriers' live prices (Rovexo\CbxCore\Sales\Shipping\Carriers).
 *
 * - `cbx_carrier_accounts`: the store's accounts with carriers - which module, its settings (secrets encrypted), which
 *   services are offered and what is added to the carrier's price.
 * - `cbx_carrier_quotes`: the carriers' answers for a short time, so that the price a buyer chose still holds when the
 *   order is placed, and a page shown twice asks once. Holds no addresses, only a hash of the question.
 *
 * Nothing changes for a store until it adds an account. Can run again.
 */

$db = KenedoPlatform::getDb();
$tail = ") ENGINE=InnoDB DEFAULT CHARSET=".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE=".ConfigboxUpdateHelper::TARGET_COLLATION;

if (ConfigboxUpdateHelper::tableExists('#__cbx_carrier_accounts') == false) {
	$db->setQuery("
	CREATE TABLE `#__cbx_carrier_accounts` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`title` VARCHAR(200) NOT NULL DEFAULT '',
		`module_key` VARCHAR(60) NOT NULL DEFAULT '',
		`settings` MEDIUMTEXT NULL,
		`is_test` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`is_active` TINYINT UNSIGNED NOT NULL DEFAULT 1,
		`services` TEXT NULL,
		`markup_percent` DECIMAL(10,4) NOT NULL DEFAULT 0,
		`markup_fixed` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`taxclass_id` INT UNSIGNED NULL DEFAULT NULL,
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`),
		KEY `is_active` (`is_active`, `ordering`),
		KEY `taxclass_id` (`taxclass_id`),
		CONSTRAINT `#__cbx_carrier_accounts_fk_taxclass` FOREIGN KEY (`taxclass_id`) REFERENCES `#__cbx_tax_classes` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
	".$tail);
	$db->query();
}

// How the carrier answered last, for the list in the back office
if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_carrier_accounts', 'answered_at') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_carrier_accounts`
		ADD `answered_at` DATETIME NULL DEFAULT NULL,
		ADD `problem_kind` VARCHAR(20) NOT NULL DEFAULT '',
		ADD `problem` VARCHAR(500) NOT NULL DEFAULT ''");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_carrier_quotes') == false) {
	$db->setQuery("
	CREATE TABLE `#__cbx_carrier_quotes` (
		`question` CHAR(64) NOT NULL,
		`valid_until` INT UNSIGNED NOT NULL,
		`answer` MEDIUMTEXT NOT NULL,
		PRIMARY KEY (`question`),
		KEY `valid_until` (`valid_until`)
	".$tail);
	$db->query();
}
