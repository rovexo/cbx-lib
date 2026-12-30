<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Update 3.6.1 — Commerce 2 pluggable payments (Phase 1 schema).
 *
 * Adds the two payment tables and the additive order payment columns for the pluggable payment-provider
 * system (see docs/cb4-specs/com_configbox_commerce2_payment_plan.md):
 *
 *   cbx_payment_provider   — an enabled/configured provider instance for this shop (admin CRUD). Replaces the
 *                            legacy "payment method row + serialized INI params" with a typed model + JSON
 *                            settings.
 *   cbx_payment            — the transaction ledger: one row per payment attempt against an order (append-only,
 *                            auditable). UNIQUE(provider_key, transaction_id) makes a replayed webhook a no-op.
 *   cbx_order (+2 columns) — payment_provider_key / payment_transaction_id: the WINNING txn, denormalized for
 *                            quick display/filter. `paid`/`paid_on` stay the source of truth for "is it paid".
 *
 * ONLY creates/extends new-system structures; classic tables are untouched. Idempotent: CREATE TABLE IF NOT
 * EXISTS, and every ADD COLUMN / ADD FOREIGN KEY is guarded (no wrapping transaction — the update runner has
 * none, which is why each block self-guards).
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

$charset = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

// Helper: add an FK only if one doesn't already exist on that column (avoids "Duplicate foreign key
// constraint name" on re-run). $onDelete is the full "ON DELETE ..." clause.
$addFk = function($table, $column, $refTable, $refColumn, $onDelete) use ($db) {
	if (ConfigboxUpdateHelper::getFkConstraintName($table, $column) === '') {
		$db->setQuery("ALTER TABLE `".$table."` ADD FOREIGN KEY (`".$column."`) REFERENCES `".$refTable."`(`".$refColumn."`) ".$onDelete);
		$db->query();
	}
};

// ===================================================================================================
// 1. cbx_payment_provider — an enabled provider instance (admin-configured).
// ===================================================================================================

$db->setQuery("
CREATE TABLE IF NOT EXISTS `#__cbx_payment_provider` (
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`provider_key` VARCHAR(64) NOT NULL,
	`title` VARCHAR(255) NOT NULL DEFAULT '',
	`published` TINYINT(1) NOT NULL DEFAULT 0,
	`test_mode` TINYINT(1) NOT NULL DEFAULT 1,
	`ordering` INT NOT NULL DEFAULT 0,
	`settings` LONGTEXT NULL,
	`country_codes` VARCHAR(255) NULL,
	`customer_class` VARCHAR(64) NULL,
	`created_at` DATETIME NULL,
	`updated_at` DATETIME NULL,
	PRIMARY KEY (`id`),
	KEY `idx_provider_key` (`provider_key`),
	KEY `idx_provider_published` (`published`)
) ".$charset);
$db->query();

// ===================================================================================================
// 2. cbx_payment — the transaction ledger (one row per attempt; append-only / audit).
// ===================================================================================================

$db->setQuery("
CREATE TABLE IF NOT EXISTS `#__cbx_payment` (
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`order_id` INT UNSIGNED NOT NULL,
	`provider_key` VARCHAR(64) NOT NULL,
	`provider_id` INT UNSIGNED NULL,
	`status` VARCHAR(16) NOT NULL DEFAULT 'initiated',
	`amount` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`currency` CHAR(3) NOT NULL DEFAULT 'EUR',
	`transaction_id` VARCHAR(191) NULL,
	`raw_response` LONGTEXT NULL,
	`created_at` DATETIME NULL,
	`updated_at` DATETIME NULL,
	PRIMARY KEY (`id`),
	KEY `idx_payment_order` (`order_id`),
	KEY `idx_payment_status` (`status`),
	KEY `idx_payment_txn` (`transaction_id`),
	UNIQUE KEY `uq_payment_provider_txn` (`provider_key`, `transaction_id`)
) ".$charset);
$db->query();

// FKs: payment -> order (CASCADE — a deleted order takes its ledger with it); payment -> provider (SET NULL,
// so payment history survives a provider being removed).
$addFk('#__cbx_payment', 'order_id', '#__cbx_order', 'id', 'ON DELETE CASCADE');
$addFk('#__cbx_payment', 'provider_id', '#__cbx_payment_provider', 'id', 'ON DELETE SET NULL');

// ===================================================================================================
// 3. Additive order payment columns — the winning provider/txn, denormalized for display/filter.
// ===================================================================================================

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'payment_provider_key') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_order` ADD `payment_provider_key` VARCHAR(64) NULL");
	$db->query();
}
if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'payment_transaction_id') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_order` ADD `payment_transaction_id` VARCHAR(191) NULL");
	$db->query();
}
