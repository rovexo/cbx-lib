<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Update 3.6.0 — ConfigBox Commerce 2 schema (Phase 1).
 *
 * Creates the self-contained `cbx_*` party / address / quote / order / line / config tables for the new
 * commerce subsystem (see docs/cb4-specs/com_configbox_commerce2_spec.md). This script ONLY creates new
 * structures and makes one additive change to the legacy live-cart table (two nullable columns); it never
 * alters or drops any existing commerce/user table, so a shop that stays on the classic flow is untouched.
 *
 * Design constraints honoured (from the spec's Kenedo review):
 *   - Every ORM-managed table has an INT AUTO_INCREMENT surrogate PK (Kenedo intval()s the key).
 *   - Snapshot / JSON columns are LONGTEXT, engine-owned (no native JSON type — matches how the codebase
 *     already stores/decodes JSON, e.g. product_base_price_overrides).
 *   - Money DECIMAL(20,4), percent DECIMAL(5,2), currency CHAR(3), country CHAR(2), subdivision VARCHAR(6).
 *   - Quote and order (and their line / line-config tables) are SEPARATE — no polymorphic parent, so every
 *     line→doc / config→line relationship is a real single-column InnoDB FK with ON DELETE CASCADE.
 *   - The circular cbx_party.default_*_address_id <-> cbx_address.party_id pair is resolved by creating both
 *     tables first, then adding party's two default-address FKs via guarded ALTER.
 *
 * Idempotent: tables use CREATE TABLE IF NOT EXISTS; every ADD FOREIGN KEY / ADD COLUMN / seed is guarded
 * with ConfigboxUpdateHelper helpers, so a re-run or a resume after a partial failure is safe. There is no
 * transaction around the script (the update runner has none), which is exactly why each block self-guards.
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
// 1. Party layer
// ===================================================================================================

// cbx_party — a person OR an organization. The two default-address FKs are added later (circular ref).
$db->setQuery("
CREATE TABLE IF NOT EXISTS `#__cbx_party` (
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`kind` VARCHAR(16) NOT NULL DEFAULT 'person',
	`platform_user_id` INT UNSIGNED NULL,
	`display_name` VARCHAR(255) NOT NULL DEFAULT '',
	`first_name` VARCHAR(255) NULL,
	`last_name` VARCHAR(255) NULL,
	`email` VARCHAR(255) NULL,
	`phone` VARCHAR(64) NULL,
	`tax_id` VARCHAR(64) NULL,
	`tax_id_type` VARCHAR(32) NULL,
	`default_billing_address_id` INT UNSIGNED NULL,
	`default_shipping_address_id` INT UNSIGNED NULL,
	`owner_agent_party_id` INT UNSIGNED NULL,
	`is_anonymous` TINYINT(1) NOT NULL DEFAULT 0,
	`custom_fields` LONGTEXT NULL,
	`created_at` DATETIME NULL,
	`updated_at` DATETIME NULL,
	PRIMARY KEY (`id`),
	KEY `idx_party_platform_user` (`platform_user_id`),
	KEY `idx_party_owner` (`owner_agent_party_id`),
	KEY `idx_party_kind` (`kind`)
) ".$charset);
$db->query();

// cbx_party_relationship — person <-> organization edge (multi-contact B2B).
$db->setQuery("
CREATE TABLE IF NOT EXISTS `#__cbx_party_relationship` (
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`from_party_id` INT UNSIGNED NOT NULL,
	`to_party_id` INT UNSIGNED NOT NULL,
	`relation` VARCHAR(32) NOT NULL DEFAULT 'works_at',
	`is_primary` TINYINT(1) NOT NULL DEFAULT 0,
	`valid_from` DATETIME NULL,
	`valid_to` DATETIME NULL,
	`created_at` DATETIME NULL,
	`updated_at` DATETIME NULL,
	PRIMARY KEY (`id`),
	KEY `idx_rel_from` (`from_party_id`),
	KEY `idx_rel_to` (`to_party_id`)
) ".$charset);
$db->query();

// cbx_address — address book (1:n off party), ISO-coded.
$db->setQuery("
CREATE TABLE IF NOT EXISTS `#__cbx_address` (
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`party_id` INT UNSIGNED NOT NULL,
	`label` VARCHAR(64) NULL,
	`recipient_name` VARCHAR(255) NULL,
	`organization` VARCHAR(255) NULL,
	`phone` VARCHAR(64) NULL,
	`email` VARCHAR(255) NULL,
	`line1` VARCHAR(255) NULL,
	`line2` VARCHAR(255) NULL,
	`city` VARCHAR(255) NULL,
	`postal_code` VARCHAR(32) NULL,
	`country_code` CHAR(2) NULL,
	`subdivision_code` VARCHAR(6) NULL,
	`tax_id` VARCHAR(64) NULL,
	`tax_id_type` VARCHAR(32) NULL,
	`tax_id_validation_status` VARCHAR(16) NULL,
	`tax_id_validated_at` DATETIME NULL,
	`tax_id_validation_ref` VARCHAR(64) NULL,
	`custom_fields` LONGTEXT NULL,
	`created_at` DATETIME NULL,
	`updated_at` DATETIME NULL,
	PRIMARY KEY (`id`),
	KEY `idx_addr_party` (`party_id`),
	KEY `idx_addr_country` (`country_code`)
) ".$charset);
$db->query();

// ===================================================================================================
// 2. Documents — quote & order (separate tables, shared shape)
// ===================================================================================================

$db->setQuery("
CREATE TABLE IF NOT EXISTS `#__cbx_quote` (
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`quote_number` VARCHAR(40) NOT NULL,
	`author_party_id` INT UNSIGNED NOT NULL,
	`customer_party_id` INT UNSIGNED NOT NULL,
	`created_by_party_id` INT UNSIGNED NULL,
	`billing_address_id` INT UNSIGNED NULL,
	`shipping_address_id` INT UNSIGNED NULL,
	`billing_address_snapshot` LONGTEXT NULL,
	`shipping_address_snapshot` LONGTEXT NULL,
	`status` VARCHAR(16) NOT NULL DEFAULT 'draft',
	`valid_until` DATE NULL,
	`currency` CHAR(3) NOT NULL DEFAULT 'EUR',
	`total_net` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`total_tax` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`total_gross` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`total_discount` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`tax_breakdown` LONGTEXT NULL,
	`discount_pct` DECIMAL(5,2) NULL,
	`discount_reason` VARCHAR(255) NULL,
	`commission_pct` DECIMAL(5,2) NULL,
	`converted_order_id` INT UNSIGNED NULL,
	`source` VARCHAR(16) NOT NULL DEFAULT 'native',
	`created_at` DATETIME NULL,
	`updated_at` DATETIME NULL,
	PRIMARY KEY (`id`),
	UNIQUE KEY `uq_quote_number` (`quote_number`),
	UNIQUE KEY `uq_quote_converted` (`converted_order_id`),
	KEY `idx_quote_author` (`author_party_id`),
	KEY `idx_quote_customer` (`customer_party_id`),
	KEY `idx_quote_status` (`status`),
	KEY `idx_quote_source` (`source`)
) ".$charset);
$db->query();

$db->setQuery("
CREATE TABLE IF NOT EXISTS `#__cbx_order` (
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`order_number` VARCHAR(40) NOT NULL,
	`author_party_id` INT UNSIGNED NOT NULL,
	`customer_party_id` INT UNSIGNED NOT NULL,
	`created_by_party_id` INT UNSIGNED NULL,
	`billing_address_id` INT UNSIGNED NULL,
	`shipping_address_id` INT UNSIGNED NULL,
	`billing_address_snapshot` LONGTEXT NULL,
	`shipping_address_snapshot` LONGTEXT NULL,
	`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
	`paid` TINYINT(1) NOT NULL DEFAULT 0,
	`paid_on` DATETIME NULL,
	`origin_quote_id` INT UNSIGNED NULL,
	`currency` CHAR(3) NOT NULL DEFAULT 'EUR',
	`total_net` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`total_tax` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`total_gross` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`total_discount` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`tax_breakdown` LONGTEXT NULL,
	`commission_pct` DECIMAL(5,2) NULL,
	`source` VARCHAR(16) NOT NULL DEFAULT 'native',
	`import_batch_id` VARCHAR(40) NULL,
	`created_at` DATETIME NULL,
	`updated_at` DATETIME NULL,
	PRIMARY KEY (`id`),
	UNIQUE KEY `uq_order_number` (`order_number`),
	UNIQUE KEY `uq_order_origin_quote` (`origin_quote_id`),
	KEY `idx_order_author` (`author_party_id`),
	KEY `idx_order_customer` (`customer_party_id`),
	KEY `idx_order_status` (`status`),
	KEY `idx_order_source` (`source`)
) ".$charset);
$db->query();

// ===================================================================================================
// 3. Lines & per-line config (separate per document; real FKs; CASCADE)
// ===================================================================================================

$lineCols = function($parentCol, $withOrderExtras) {
	$extras = $withOrderExtras
		? "`origin_line_item_id` INT UNSIGNED NULL,\n\t`import_adjustment_net` DECIMAL(20,4) NULL,\n\t"
		: "";
	return "
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`".$parentCol."` INT UNSIGNED NOT NULL,
	`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
	`product_id` INT UNSIGNED NULL,
	`product_snapshot` LONGTEXT NULL,
	".$extras."`quantity` INT UNSIGNED NOT NULL DEFAULT 1,
	`unit_price_net` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`line_total_net` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`price_override_net` DECIMAL(20,4) NULL,
	`override_reason` VARCHAR(255) NULL,
	`overridden_by_party_id` INT UNSIGNED NULL,
	`tax_category` VARCHAR(64) NULL,
	`tax_status` VARCHAR(16) NOT NULL DEFAULT 'taxable',
	`taxable_amount` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`tax_rate` DECIMAL(7,4) NOT NULL DEFAULT 0,
	`tax_amount` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`tax_behavior` VARCHAR(12) NOT NULL DEFAULT 'exclusive',
	`taxability_reason` VARCHAR(64) NULL,
	`custom_fields` LONGTEXT NULL,
	`created_at` DATETIME NULL,
	`updated_at` DATETIME NULL,
	PRIMARY KEY (`id`)";
};

$db->setQuery("CREATE TABLE IF NOT EXISTS `#__cbx_quote_line` (".$lineCols('quote_id', false).",
	KEY `idx_qline_quote` (`quote_id`)
) ".$charset);
$db->query();

$db->setQuery("CREATE TABLE IF NOT EXISTS `#__cbx_order_line` (".$lineCols('order_id', true).",
	KEY `idx_oline_order` (`order_id`),
	KEY `idx_oline_origin` (`origin_line_item_id`)
) ".$charset);
$db->query();

$configCols = function($parentCol) {
	return "
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`".$parentCol."` INT UNSIGNED NOT NULL,
	`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
	`question_id` INT UNSIGNED NULL,
	`answer_id` INT UNSIGNED NULL,
	`question_snapshot` LONGTEXT NULL,
	`value` TEXT NULL,
	`output_value` TEXT NULL,
	`price_net` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`weight` DECIMAL(20,3) NOT NULL DEFAULT 0,
	`show_in_overviews` TINYINT(1) NOT NULL DEFAULT 1,
	`created_at` DATETIME NULL,
	`updated_at` DATETIME NULL,
	PRIMARY KEY (`id`)";
};

$db->setQuery("CREATE TABLE IF NOT EXISTS `#__cbx_quote_line_config` (".$configCols('line_id').",
	KEY `idx_qcfg_line` (`line_id`)
) ".$charset);
$db->query();

$db->setQuery("CREATE TABLE IF NOT EXISTS `#__cbx_order_line_config` (".$configCols('line_id').",
	KEY `idx_ocfg_line` (`line_id`)
) ".$charset);
$db->query();

// ===================================================================================================
// 4. Frozen per-jurisdiction tax rate rows (audit / re-derivation)
// ===================================================================================================

$taxRateCols = function($parentCol) {
	return "
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`".$parentCol."` INT UNSIGNED NOT NULL,
	`line_id` INT UNSIGNED NULL,
	`jurisdiction` VARCHAR(64) NOT NULL DEFAULT '',
	`tax_name` VARCHAR(64) NOT NULL DEFAULT '',
	`rate` DECIMAL(7,4) NOT NULL DEFAULT 0,
	`taxable_amount` DECIMAL(20,4) NOT NULL DEFAULT 0,
	`tax_amount` DECIMAL(20,4) NOT NULL DEFAULT 0,
	PRIMARY KEY (`id`)";
};

$db->setQuery("CREATE TABLE IF NOT EXISTS `#__cbx_quote_tax_rate` (".$taxRateCols('quote_id').",
	KEY `idx_qtr_quote` (`quote_id`), KEY `idx_qtr_line` (`line_id`)
) ".$charset);
$db->query();

$db->setQuery("CREATE TABLE IF NOT EXISTS `#__cbx_order_tax_rate` (".$taxRateCols('order_id').",
	KEY `idx_otr_order` (`order_id`), KEY `idx_otr_line` (`line_id`)
) ".$charset);
$db->query();

// ===================================================================================================
// 5. Lifecycle key/value store
// ===================================================================================================

$db->setQuery("
CREATE TABLE IF NOT EXISTS `#__cbx_commerce2_sysvar` (
	`k` VARCHAR(64) NOT NULL,
	`v` TEXT NULL,
	PRIMARY KEY (`k`)
) ".$charset);
$db->query();

// Seed the mode flag (off | eval | live) if not present. INSERT IGNORE keeps re-runs safe.
$db->setQuery("INSERT IGNORE INTO `#__cbx_commerce2_sysvar` (`k`, `v`) VALUES ('mode', 'off')");
$db->query();

// ===================================================================================================
// 6. Foreign keys (added after all tables exist; each guarded for idempotent re-runs)
// ===================================================================================================

// Party self-ref + the circular default-address pair.
$addFk('#__cbx_party', 'owner_agent_party_id', '#__cbx_party', 'id', 'ON DELETE SET NULL');
$addFk('#__cbx_party', 'default_billing_address_id', '#__cbx_address', 'id', 'ON DELETE SET NULL');
$addFk('#__cbx_party', 'default_shipping_address_id', '#__cbx_address', 'id', 'ON DELETE SET NULL');

// Party relationships.
$addFk('#__cbx_party_relationship', 'from_party_id', '#__cbx_party', 'id', 'ON DELETE CASCADE');
$addFk('#__cbx_party_relationship', 'to_party_id', '#__cbx_party', 'id', 'ON DELETE CASCADE');

// Address -> party.
$addFk('#__cbx_address', 'party_id', '#__cbx_party', 'id', 'ON DELETE CASCADE');

// Quote FKs. author/customer are RESTRICT (a document must keep its parties); addresses are SET NULL
// (the frozen snapshot is the record of truth — the pointer is provenance only).
$addFk('#__cbx_quote', 'author_party_id', '#__cbx_party', 'id', 'ON DELETE RESTRICT');
$addFk('#__cbx_quote', 'customer_party_id', '#__cbx_party', 'id', 'ON DELETE RESTRICT');
$addFk('#__cbx_quote', 'billing_address_id', '#__cbx_address', 'id', 'ON DELETE SET NULL');
$addFk('#__cbx_quote', 'shipping_address_id', '#__cbx_address', 'id', 'ON DELETE SET NULL');

// Order FKs (mirror quote) + origin_quote_id link.
$addFk('#__cbx_order', 'author_party_id', '#__cbx_party', 'id', 'ON DELETE RESTRICT');
$addFk('#__cbx_order', 'customer_party_id', '#__cbx_party', 'id', 'ON DELETE RESTRICT');
$addFk('#__cbx_order', 'billing_address_id', '#__cbx_address', 'id', 'ON DELETE SET NULL');
$addFk('#__cbx_order', 'shipping_address_id', '#__cbx_address', 'id', 'ON DELETE SET NULL');
$addFk('#__cbx_order', 'origin_quote_id', '#__cbx_quote', 'id', 'ON DELETE SET NULL');
// Close the quote->order link now that both tables exist.
$addFk('#__cbx_quote', 'converted_order_id', '#__cbx_order', 'id', 'ON DELETE SET NULL');

// Lines -> documents (CASCADE — owned children).
$addFk('#__cbx_quote_line', 'quote_id', '#__cbx_quote', 'id', 'ON DELETE CASCADE');
$addFk('#__cbx_order_line', 'order_id', '#__cbx_order', 'id', 'ON DELETE CASCADE');

// Line config -> lines (CASCADE).
$addFk('#__cbx_quote_line_config', 'line_id', '#__cbx_quote_line', 'id', 'ON DELETE CASCADE');
$addFk('#__cbx_order_line_config', 'line_id', '#__cbx_order_line', 'id', 'ON DELETE CASCADE');

// Tax rate rows -> documents (CASCADE).
$addFk('#__cbx_quote_tax_rate', 'quote_id', '#__cbx_quote', 'id', 'ON DELETE CASCADE');
$addFk('#__cbx_order_tax_rate', 'order_id', '#__cbx_order', 'id', 'ON DELETE CASCADE');

// ===================================================================================================
// 7. Additive legacy touch: bind a live cart to author/customer parties (Phase 1 reuses the legacy cart).
//    These are nullable and unused by the classic flow, so classic behaviour is unchanged.
// ===================================================================================================

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_carts', 'cbx_author_party_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_carts` ADD `cbx_author_party_id` INT UNSIGNED NULL");
	$db->query();
}
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_carts', 'cbx_customer_party_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_carts` ADD `cbx_customer_party_id` INT UNSIGNED NULL");
	$db->query();
}
