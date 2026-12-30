<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Sales partners: regional sales managers, territories, and a contact person with two names.
 *
 * 1. REGIONAL SALES MANAGERS. The people at the store who look after sales partners
 *    (`cbx_regional_sales_manager`). A sales partner names one (`regional_sales_manager_id`).
 *
 * 2. TERRITORIES. Where a partner sells (`cbx_sales_partner_territory`): a country, or one level
 *    below it - `region_code` is the ISO 3166-2 code of a state or province ('' = the whole country).
 *    Two partners may share a territory; overlaps are reported, not prevented, so there is no unique
 *    key across partners - only within one.
 *
 * 3. THE CONTACT PERSON'S NAME becomes first and last name. An existing `contact_name` is split at
 *    its last space ("Anna Maria Huber" -> "Anna Maria" / "Huber"; a single word is a last name), and
 *    the old column is dropped once both new ones exist.
 *
 * Every block is guarded: there is no transaction around an update script.
 *
 * @see ConfigboxCommerce2Territory
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

$tableTail = ") ENGINE=InnoDB DEFAULT CHARSET=".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE=".ConfigboxUpdateHelper::TARGET_COLLATION;

// Sales partners arrive with 3.8.42, and only where Commerce 2 exists.
if (ConfigboxUpdateHelper::tableExists('#__cbx_sales_partner') == false) {
	return;
}

// ---------------------------------------------------------------------------------------------
// 1. Regional sales managers
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__cbx_regional_sales_manager') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_regional_sales_manager` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`first_name` VARCHAR(120) NOT NULL DEFAULT '',
		`last_name` VARCHAR(120) NOT NULL DEFAULT '',
		`display_name` VARCHAR(255) NOT NULL DEFAULT '',
		`email` VARCHAR(255) NULL DEFAULT NULL,
		`phone` VARCHAR(60) NULL DEFAULT NULL,
		`notes` TEXT NULL,
		`published` TINYINT UNSIGNED NOT NULL DEFAULT 1,
		`created_at` DATETIME NULL DEFAULT NULL,
		`updated_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `idx_regional_sales_manager_name` (`display_name`)
	".$tableTail);
	$db->query();

}

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_sales_partner', 'regional_sales_manager_id') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_sales_partner` ADD `regional_sales_manager_id` INT UNSIGNED NULL DEFAULT NULL AFTER `customer_group_id`, ADD KEY `idx_sales_partner_manager` (`regional_sales_manager_id`)");
	$db->query();
}

// A manager who leaves takes nobody's partner record with them.
if (ConfigboxUpdateHelper::getFkConstraintName('#__cbx_sales_partner', 'regional_sales_manager_id') == '') {
	$db->setQuery("ALTER TABLE `#__cbx_sales_partner` ADD CONSTRAINT `fk_sales_partner_manager` FOREIGN KEY (`regional_sales_manager_id`) REFERENCES `#__cbx_regional_sales_manager` (`id`) ON DELETE SET NULL");
	$db->query();
}

// ---------------------------------------------------------------------------------------------
// 2. Territories
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__cbx_sales_partner_territory') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_sales_partner_territory` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`sales_partner_id` INT UNSIGNED NOT NULL,
		`country_code` CHAR(2) NOT NULL,
		`region_code` VARCHAR(12) NOT NULL DEFAULT '',
		`created_at` DATETIME NULL DEFAULT NULL,
		`updated_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uq_sales_partner_territory` (`sales_partner_id`, `country_code`, `region_code`),
		KEY `idx_sales_partner_territory_place` (`country_code`, `region_code`),
		CONSTRAINT `fk_sales_partner_territory_partner` FOREIGN KEY (`sales_partner_id`) REFERENCES `#__cbx_sales_partner` (`id`) ON DELETE CASCADE
	".$tableTail);
	$db->query();

}

// ---------------------------------------------------------------------------------------------
// 3. The contact person: first and last name
// ---------------------------------------------------------------------------------------------

$nameColumns = array(
	'contact_first_name' => "ADD `contact_first_name` VARCHAR(120) NULL DEFAULT NULL AFTER `country_code`",
	'contact_last_name'  => "ADD `contact_last_name` VARCHAR(120) NULL DEFAULT NULL AFTER `contact_first_name`",
);

$missing = array();

foreach ($nameColumns as $column => $ddl) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_sales_partner', $column) == false) {
		$missing[] = $ddl;
	}
}

if ($missing) {
	$db->setQuery("ALTER TABLE `#__cbx_sales_partner` ".implode(', ', $missing));
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_sales_partner', 'contact_name')) {

	// Only rows that were not carried over yet - a second run after a failure splits nothing twice.
	$db->setQuery("UPDATE `#__cbx_sales_partner`
		SET `contact_last_name` = TRIM(SUBSTRING_INDEX(TRIM(`contact_name`), ' ', -1)),
			`contact_first_name` = NULLIF(TRIM(LEFT(TRIM(`contact_name`), CHAR_LENGTH(TRIM(`contact_name`)) - CHAR_LENGTH(SUBSTRING_INDEX(TRIM(`contact_name`), ' ', -1)))), '')
		WHERE `contact_name` IS NOT NULL AND TRIM(`contact_name`) != '' AND `contact_first_name` IS NULL AND `contact_last_name` IS NULL");
	$db->query();

	$db->setQuery("ALTER TABLE `#__cbx_sales_partner` DROP COLUMN `contact_name`");
	$db->query();

}
