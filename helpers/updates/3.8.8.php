<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.8 — the payments subsystem (docs/technical/com_configbox_payments.md).
 *
 * Adds the payment ledger and its append-only event log, the provider binding on payment methods,
 * and the fire-once tracking stamp on order records. Changes NO historical data: existing orders,
 * methods and connectors behave exactly as before until a method is bound to a new-style provider.
 */

$db = KenedoPlatform::getDb();

// The ledger: one row per payment attempt. Amount in MINOR UNITS (cents/rappen) — payments math in
// decimals is how rounding disputes are born; the service converts at the boundary.
if (ConfigboxUpdateHelper::tableExists('#__configbox_payments') == false) {
	$db->setQuery("
	CREATE TABLE `#__configbox_payments` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`order_id` INT UNSIGNED NOT NULL,
		`provider` VARCHAR(50) NOT NULL,
		`flow` VARCHAR(20) NOT NULL,
		`state` VARCHAR(20) NOT NULL DEFAULT 'created',
		`amount_minor` BIGINT NOT NULL,
		`currency` CHAR(3) NOT NULL,
		`test_mode` TINYINT(1) NOT NULL DEFAULT 0,
		`provider_ref` VARCHAR(191) NOT NULL DEFAULT '',
		`transfer_reference` VARCHAR(50) NOT NULL DEFAULT '',
		`created` DATETIME NOT NULL,
		`updated` DATETIME NOT NULL,
		`settled_at` DATETIME NULL,
		`meta` MEDIUMTEXT NULL,
		PRIMARY KEY (`id`),
		KEY `idx_order` (`order_id`),
		KEY `idx_state` (`state`),
		KEY `idx_provider_ref` (`provider_ref`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

// The event log: append-only, one row per fact. `dedup_key` carries the PSP's event id — the UNIQUE
// key is what makes webhook replays safe BY SCHEMA rather than by code discipline.
if (ConfigboxUpdateHelper::tableExists('#__configbox_payment_events') == false) {
	$db->setQuery("
	CREATE TABLE `#__configbox_payment_events` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`payment_id` INT UNSIGNED NULL,
		`order_id` INT UNSIGNED NULL,
		`occurred` DATETIME(3) NOT NULL,
		`actor` VARCHAR(20) NOT NULL,
		`type` VARCHAR(30) NOT NULL,
		`old_state` VARCHAR(20) NOT NULL DEFAULT '',
		`new_state` VARCHAR(20) NOT NULL DEFAULT '',
		`message` VARCHAR(500) NOT NULL DEFAULT '',
		`payload` MEDIUMTEXT NULL,
		`dedup_key` VARCHAR(191) NULL,
		PRIMARY KEY (`id`),
		KEY `idx_payment` (`payment_id`),
		KEY `idx_order` (`order_id`),
		UNIQUE KEY `uq_dedup` (`dedup_key`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

// Real FKs, guarded the way the skill demands (re-adding an auto-named constraint throws).
if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_payments', 'order_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_payments`
		ADD FOREIGN KEY (`order_id`) REFERENCES `#__cbcheckout_order_records`(`id`) ON DELETE CASCADE");
	$db->query();
}
if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_payment_events', 'payment_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_payment_events`
		ADD FOREIGN KEY (`payment_id`) REFERENCES `#__configbox_payments`(`id`) ON DELETE CASCADE");
	$db->query();
}

// A payment method can now point at a new-style provider. Methods with a legacy connector keep
// their connector_name; a method carrying BOTH is refused at save time, not here.
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_payment_methods', 'provider') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_payment_methods` ADD `provider` VARCHAR(50) NOT NULL DEFAULT ''");
	$db->query();
}

// The fire-once stamp for purchase tracking (docs §6). NULL = never emitted.
if (ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_records', 'tracking_fired_at') == false) {
	$db->setQuery("ALTER TABLE `#__cbcheckout_order_records` ADD `tracking_fired_at` DATETIME NULL");
	$db->query();
}
