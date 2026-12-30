<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.900 - dispatch: packing orders and handing the parcels over (Rovexo\CbxCore\Sales\Shipping\Dispatch).
 *
 * - `cbx_packages`: a parcel somebody packs or packed for an order - its size, weight, label and tracking number.
 *   `cbx_package_items`: which pieces of which order line are in it.
 * - `cbx_carrier_pickups`: pick-ups booked with a carrier.
 * - Orders: when the pick list was printed, and the details for customs (JSON).
 * - Products: the customs tariff number and the country they are made in.
 * - Settings: `dispatch_enabled`, on for everybody.
 *
 * Orders shipped before this have no parcels and need none: their status says that they are gone. Can run again.
 */

$db = KenedoPlatform::getDb();

$end = ") ENGINE=InnoDB DEFAULT CHARSET=".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE=".ConfigboxUpdateHelper::TARGET_COLLATION;
$text = "CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";

if (ConfigboxUpdateHelper::tableExists('#__cbx_carrier_pickups') == false) {
	$db->setQuery("
	CREATE TABLE `#__cbx_carrier_pickups` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`account_id` INT UNSIGNED NULL DEFAULT NULL,
		`reference` VARCHAR(191) NOT NULL DEFAULT '',
		`day` DATE NOT NULL,
		`from_time` VARCHAR(5) NOT NULL,
		`until_time` VARCHAR(5) NOT NULL,
		`parcels` INT UNSIGNED NOT NULL DEFAULT 0,
		`price` DECIMAL(20,4) NULL DEFAULT NULL,
		`currency` VARCHAR(3) NOT NULL DEFAULT '',
		`created_at` DATETIME NOT NULL,
		PRIMARY KEY (`id`),
		KEY `account_id` (`account_id`),
		CONSTRAINT `#__cbx_carrier_pickups_fk_account` FOREIGN KEY (`account_id`) REFERENCES `#__cbx_carrier_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
	".$end);
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_packages') == false) {
	$db->setQuery("
	CREATE TABLE `#__cbx_packages` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`order_id` INT UNSIGNED NOT NULL,
		`state` VARCHAR(16) NOT NULL DEFAULT 'draft',
		`length` DECIMAL(10,2) NOT NULL DEFAULT 0,
		`width` DECIMAL(10,2) NOT NULL DEFAULT 0,
		`height` DECIMAL(10,2) NOT NULL DEFAULT 0,
		`weight` DECIMAL(10,3) NOT NULL DEFAULT 0,
		`carrier` VARCHAR(64) NOT NULL DEFAULT '',
		`tracking_number` VARCHAR(128) NOT NULL DEFAULT '',
		`account_id` INT UNSIGNED NULL DEFAULT NULL,
		`service` VARCHAR(191) NOT NULL DEFAULT '',
		`service_title` VARCHAR(191) NOT NULL DEFAULT '',
		`label_state` VARCHAR(16) NOT NULL DEFAULT '',
		`label_tried_at` INT UNSIGNED NOT NULL DEFAULT 0,
		`label_reference` VARCHAR(191) NOT NULL DEFAULT '',
		`label_price` DECIMAL(20,4) NULL DEFAULT NULL,
		`label_currency` VARCHAR(3) NOT NULL DEFAULT '',
		`label_file` VARCHAR(191) NOT NULL DEFAULT '',
		`customs_file` VARCHAR(191) NOT NULL DEFAULT '',
		`pickup_id` INT UNSIGNED NULL DEFAULT NULL,
		`shipment_id` INT UNSIGNED NULL DEFAULT NULL,
		`created_at` DATETIME NOT NULL,
		`packed_at` DATETIME NULL DEFAULT NULL,
		`handed_over_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `order_state` (`order_id`, `state`),
		KEY `state` (`state`),
		KEY `account_id` (`account_id`),
		KEY `pickup_id` (`pickup_id`),
		KEY `shipment_id` (`shipment_id`),
		CONSTRAINT `#__cbx_packages_fk_order` FOREIGN KEY (`order_id`) REFERENCES `#__cbx_order` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
		CONSTRAINT `#__cbx_packages_fk_account` FOREIGN KEY (`account_id`) REFERENCES `#__cbx_carrier_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
		CONSTRAINT `#__cbx_packages_fk_pickup` FOREIGN KEY (`pickup_id`) REFERENCES `#__cbx_carrier_pickups` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
		CONSTRAINT `#__cbx_packages_fk_shipment` FOREIGN KEY (`shipment_id`) REFERENCES `#__cbx_shipments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
	".$end);
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_package_items') == false) {
	$db->setQuery("
	CREATE TABLE `#__cbx_package_items` (
		`package_id` INT UNSIGNED NOT NULL,
		`order_line_id` INT UNSIGNED NOT NULL,
		`quantity` INT UNSIGNED NOT NULL,
		PRIMARY KEY (`package_id`, `order_line_id`),
		KEY `order_line_id` (`order_line_id`),
		CONSTRAINT `#__cbx_package_items_fk_package` FOREIGN KEY (`package_id`) REFERENCES `#__cbx_packages` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
		CONSTRAINT `#__cbx_package_items_fk_line` FOREIGN KEY (`order_line_id`) REFERENCES `#__cbx_order_line` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
	".$end);
	$db->query();
}

$columns = array(
	'#__cbx_order' => array(
		'pick_list_at' => "DATETIME NULL DEFAULT NULL",
		'customs_details' => "TEXT ".$text." NULL DEFAULT NULL",
	),
	'#__cbx_products' => array(
		'customs_tariff_number' => "VARCHAR(20) ".$text." NOT NULL DEFAULT ''",
		'customs_origin_country' => "INT UNSIGNED NULL DEFAULT NULL",
	),
	'#__cbx_config' => array(
		'dispatch_enabled' => "TINYINT UNSIGNED NOT NULL DEFAULT 1",
	),
);

foreach ($columns as $table => $fields) {
	$add = array();
	foreach ($fields as $name => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $name) == false) {
			$add[] = "ADD `".$name."` ".$definition;
		}
	}
	if ($add) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $add));
		$db->query();
	}
}

// Products and settings are remembered with their columns
ConfigboxCacheHelper::purgeCache();
