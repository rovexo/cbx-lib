<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.890 - the shipments of an order (Rovexo\CbxCore\Sales\Shipping\Shipments).
 *
 * `cbx_shipments`: one row per tracking number, any number per order, each with the carrier account that is asked for
 * its status. `is_from_order` marks the one that follows the order's own carrier and tracking number fields; existing
 * orders get theirs when the status update runs. `events` is what the carrier said last, as JSON.
 *
 * Can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_shipments') == false) {
	$db->setQuery("
	CREATE TABLE `#__cbx_shipments` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`order_id` INT UNSIGNED NOT NULL,
		`account_id` INT UNSIGNED NULL DEFAULT NULL,
		`carrier` VARCHAR(64) NOT NULL DEFAULT '',
		`tracking_number` VARCHAR(128) NOT NULL,
		`is_from_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`status` VARCHAR(20) NOT NULL DEFAULT 'unknown',
		`expected_on` DATE NULL DEFAULT NULL,
		`events` MEDIUMTEXT NULL,
		`created_at` DATETIME NOT NULL,
		`checked_at` DATETIME NULL DEFAULT NULL,
		`next_check` INT UNSIGNED NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `order_number` (`order_id`, `tracking_number`),
		KEY `next_check` (`next_check`),
		KEY `account_id` (`account_id`),
		CONSTRAINT `#__cbx_shipments_fk_order` FOREIGN KEY (`order_id`) REFERENCES `#__cbx_order` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
		CONSTRAINT `#__cbx_shipments_fk_account` FOREIGN KEY (`account_id`) REFERENCES `#__cbx_carrier_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE=".ConfigboxUpdateHelper::TARGET_COLLATION);
	$db->query();
}
