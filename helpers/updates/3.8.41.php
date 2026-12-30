<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Materials lists: a bill of materials built from the configuration.
 *
 * A parts catalogue that only REFERENCES an ERP (part number, source, the ERP's own id), a materials
 * list per product whose rows say "this part, in this quantity, when this condition holds", and a
 * frozen copy of the resolved list on every order line. The design, the reasons and the phasing are in
 * docs/internal/specs/com_configbox_bom_proposal.md; this script is its DDL.
 *
 * THE WHOLE SCHEMA AT ONCE, though the feature lands in phases: the tables reference each other
 * (rows point at kits, choices at rows, sync logs at sources), and a schema that grows a column per
 * phase is one that needs a migration per phase and a repair when two of them cross. Unused tables
 * are harmless; a half-declared graph is not.
 *
 * Every block is guarded, because there is no transaction around an update script and a re-run after
 * a partial failure must be safe. FKs are added by name so a re-run cannot trip on MySQL's
 * auto-generated constraint names.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

$tableTail = ") ENGINE=InnoDB DEFAULT CHARSET=".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE=".ConfigboxUpdateHelper::TARGET_COLLATION;

// ---------------------------------------------------------------------------------------------
// The catalogue: where parts come from, the parts, and what each sync did.
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_part_sources') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_part_sources` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`title` VARCHAR(200) NOT NULL DEFAULT '',
		`source_key` VARCHAR(60) NOT NULL DEFAULT '',
		`settings` MEDIUMTEXT NULL,
		`is_active` TINYINT UNSIGNED NOT NULL DEFAULT 1,
		`last_sync_at` DATETIME NULL DEFAULT NULL,
		`last_sync_status` VARCHAR(20) NOT NULL DEFAULT '',
		`last_sync_message` VARCHAR(500) NOT NULL DEFAULT '',
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`)
	".$tableTail);
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_parts') == false) {

	// `part_number` is unique INSTALL-WIDE, across sources: it is the one key a human, a CSV, a product
	// package and an adopting import can all agree on. `status` is active | provisional | obsolete.
	// `source_payload` is the raw imported record, engine-owned JSON with no property definition.
	$db->setQuery("
	CREATE TABLE `#__configbox_parts` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`part_number` VARCHAR(100) NOT NULL,
		`title` VARCHAR(255) NOT NULL DEFAULT '',
		`description` TEXT NULL,
		`unit` VARCHAR(20) NOT NULL DEFAULT 'pc',
		`pack_size` DECIMAL(20,4) NULL DEFAULT NULL,
		`weight` DECIMAL(20,4) NULL DEFAULT NULL,
		`unit_cost` DECIMAL(20,4) NULL DEFAULT NULL,
		`revision` VARCHAR(40) NOT NULL DEFAULT '',
		`status` VARCHAR(20) NOT NULL DEFAULT 'active',
		`source_id` INT UNSIGNED NULL DEFAULT NULL,
		`external_id` VARCHAR(190) NULL DEFAULT NULL,
		`source_payload` MEDIUMTEXT NULL,
		`last_synced_at` DATETIME NULL DEFAULT NULL,
		`last_sync_run_id` INT UNSIGNED NULL DEFAULT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		`updated_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `part_number` (`part_number`),
		UNIQUE KEY `source_external` (`source_id`, `external_id`),
		KEY `status` (`status`),
		CONSTRAINT `#__configbox_parts_fk_source` FOREIGN KEY (`source_id`) REFERENCES `#__configbox_part_sources` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}

// Which run last saw a part. Obsoleting after a complete run compares run ids, not timestamps: two
// runs inside one second (pushed batches, a retry after a failure) would otherwise look like one.
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_parts', 'last_sync_run_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_parts` ADD `last_sync_run_id` INT UNSIGNED NULL DEFAULT NULL AFTER `last_synced_at`");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_part_sync_log') == false) {

	// `state` is the adapter's resume point (a next link, an offset, a cursor), engine-owned JSON: a
	// run that hits its request budget stops cleanly and continues on the next tick.
	$db->setQuery("
	CREATE TABLE `#__configbox_part_sync_log` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`source_id` INT UNSIGNED NOT NULL,
		`mode` VARCHAR(20) NOT NULL DEFAULT 'full',
		`started_at` DATETIME NOT NULL,
		`finished_at` DATETIME NULL DEFAULT NULL,
		`status` VARCHAR(20) NOT NULL DEFAULT 'running',
		`seen_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`created_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`updated_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`adopted_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`obsoleted_count` INT UNSIGNED NOT NULL DEFAULT 0,
		`state` MEDIUMTEXT NULL,
		`message` TEXT NULL,
		PRIMARY KEY (`id`),
		KEY `source_id` (`source_id`),
		CONSTRAINT `#__configbox_part_sync_log_fk_source` FOREIGN KEY (`source_id`) REFERENCES `#__configbox_part_sources` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}

// ---------------------------------------------------------------------------------------------
// Kits: a reusable, UNCONDITIONAL set of parts shared across products. Rules and calculations are
// scoped to one product, so nothing shared across products can carry either - the condition sits
// on the row that pulls the kit in.
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_bom_kits') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_bom_kits` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`name` VARCHAR(200) NOT NULL DEFAULT '',
		`note` VARCHAR(255) NOT NULL DEFAULT '',
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`)
	".$tableTail);
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_bom_kit_items') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_bom_kit_items` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`kit_id` INT UNSIGNED NOT NULL,
		`part_id` INT UNSIGNED NOT NULL,
		`quantity` DECIMAL(20,4) NOT NULL DEFAULT 1.0000,
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`),
		KEY `kit_id` (`kit_id`),
		KEY `part_id` (`part_id`),
		CONSTRAINT `#__configbox_bom_kit_items_fk_kit` FOREIGN KEY (`kit_id`) REFERENCES `#__configbox_bom_kits` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_kit_items_fk_part` FOREIGN KEY (`part_id`) REFERENCES `#__configbox_parts` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}

// ---------------------------------------------------------------------------------------------
// The materials list of a product: groups (rows under one shared condition) and rows.
//
// Groups are their own table rather than a self-reference on rows: Kenedo aliases a join by the
// parent MODEL name, so a self-referential parent_id cannot be a stock join, and a separate model
// makes group_id an ordinary reference that copy and transfer re-aim with no new code.
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_bom_groups') == false) {

	// `expect` is '' | exactly_one | at_least_one - what the group promises about its rows.
	$db->setQuery("
	CREATE TABLE `#__configbox_bom_groups` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`product_id` INT UNSIGNED NOT NULL,
		`title` VARCHAR(255) NOT NULL DEFAULT '',
		`rules` TEXT NULL,
		`expect` VARCHAR(20) NOT NULL DEFAULT '',
		`published` TINYINT UNSIGNED NOT NULL DEFAULT 1,
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`),
		KEY `product_id` (`product_id`),
		CONSTRAINT `#__configbox_bom_groups_fk_product` FOREIGN KEY (`product_id`) REFERENCES `#__configbox_products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_bom_items') == false) {

	// `kind` is part | choice | pattern | kit, or a customization-added kind - HOW the part is chosen.
	// `measure` is quantity | cut - HOW MUCH of it: a plain quantity, or pieces x length (x width) in
	// cut_unit with the consumption derived (the cut_* columns). The two are independent. The
	// kind-specific columns are nullable; which apply is the model's business (appliesWhen), not the
	// schema's. `rounding` is none | whole | pack and is applied ONCE, on the line total.
	// The FKs to questions, calculations and parts are RESTRICT as a backstop only - the readable
	// refusal comes from the models' delete guards.
	$db->setQuery("
	CREATE TABLE `#__configbox_bom_items` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`product_id` INT UNSIGNED NOT NULL,
		`group_id` INT UNSIGNED NULL DEFAULT NULL,
		`kind` VARCHAR(20) NOT NULL DEFAULT 'part',
		`part_id` INT UNSIGNED NULL DEFAULT NULL,
		`part_number_pattern` VARCHAR(255) NULL DEFAULT NULL,
		`kit_id` INT UNSIGNED NULL DEFAULT NULL,
		`kind_settings` MEDIUMTEXT NULL,
		`row_question_id` INT UNSIGNED NULL DEFAULT NULL,
		`column_question_id` INT UNSIGNED NULL DEFAULT NULL,
		`measure` VARCHAR(20) NOT NULL DEFAULT 'quantity',
		`quantity` DECIMAL(20,4) NOT NULL DEFAULT 1.0000,
		`quantity_calculation_id` INT UNSIGNED NULL DEFAULT NULL,
		`scrap_percent` DECIMAL(7,4) NOT NULL DEFAULT 0.0000,
		`rounding` VARCHAR(20) NOT NULL DEFAULT 'none',
		`cut_pieces` DECIMAL(20,4) NULL DEFAULT NULL,
		`cut_pieces_calculation_id` INT UNSIGNED NULL DEFAULT NULL,
		`cut_length` DECIMAL(20,4) NULL DEFAULT NULL,
		`cut_length_calculation_id` INT UNSIGNED NULL DEFAULT NULL,
		`cut_width` DECIMAL(20,4) NULL DEFAULT NULL,
		`cut_width_calculation_id` INT UNSIGNED NULL DEFAULT NULL,
		`cut_unit` VARCHAR(10) NOT NULL DEFAULT 'mm',
		`rules` TEXT NULL,
		`valid_from` DATE NULL DEFAULT NULL,
		`valid_to` DATE NULL DEFAULT NULL,
		`is_finished_item` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`note` VARCHAR(255) NOT NULL DEFAULT '',
		`published` TINYINT UNSIGNED NOT NULL DEFAULT 1,
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`),
		KEY `product_id` (`product_id`),
		KEY `group_id` (`group_id`),
		KEY `part_id` (`part_id`),
		KEY `kit_id` (`kit_id`),
		CONSTRAINT `#__configbox_bom_items_fk_product` FOREIGN KEY (`product_id`) REFERENCES `#__configbox_products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_items_fk_group` FOREIGN KEY (`group_id`) REFERENCES `#__configbox_bom_groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_items_fk_part` FOREIGN KEY (`part_id`) REFERENCES `#__configbox_parts` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_items_fk_kit` FOREIGN KEY (`kit_id`) REFERENCES `#__configbox_bom_kits` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_items_fk_row_question` FOREIGN KEY (`row_question_id`) REFERENCES `#__configbox_questions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_items_fk_column_question` FOREIGN KEY (`column_question_id`) REFERENCES `#__configbox_questions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_items_fk_quantity_calc` FOREIGN KEY (`quantity_calculation_id`) REFERENCES `#__configbox_calculations` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_items_fk_pieces_calc` FOREIGN KEY (`cut_pieces_calculation_id`) REFERENCES `#__configbox_calculations` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_items_fk_length_calc` FOREIGN KEY (`cut_length_calculation_id`) REFERENCES `#__configbox_calculations` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_items_fk_width_calc` FOREIGN KEY (`cut_width_calculation_id`) REFERENCES `#__configbox_calculations` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}

// A custom row kind's settings, a blob like a part source's (@see ConfigboxBomRowKind).
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_bom_items', 'kind_settings') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_bom_items` ADD `kind_settings` MEDIUMTEXT NULL AFTER `kit_id`");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_bom_item_choices') == false) {

	// The grid of a "chosen by answer" row, in the shape of #__configbox_calculation_matrices_data:
	// x / y hold an ANSWER ID when the axis question has answers, an INTERVAL BOUND when it takes the
	// customer's input, 0 for an unused axis. A NULL part_id is a decided "no part needed here"; a
	// missing row is an undecided cell, which the gaps report lists.
	$db->setQuery("
	CREATE TABLE `#__configbox_bom_item_choices` (
		`bom_item_id` INT UNSIGNED NOT NULL,
		`x` BIGINT NOT NULL DEFAULT 0,
		`y` BIGINT NOT NULL DEFAULT 0,
		`part_id` INT UNSIGNED NULL DEFAULT NULL,
		PRIMARY KEY (`bom_item_id`, `x`, `y`),
		KEY `part_id` (`part_id`),
		CONSTRAINT `#__configbox_bom_item_choices_fk_item` FOREIGN KEY (`bom_item_id`) REFERENCES `#__configbox_bom_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_item_choices_fk_part` FOREIGN KEY (`part_id`) REFERENCES `#__configbox_parts` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_bom_item_attributes') == false) {

	// Free attributes a line carries to production - a colour code, an engraving text, a drilling
	// pattern. `source` is text | answer_code | entry | calculation.
	$db->setQuery("
	CREATE TABLE `#__configbox_bom_item_attributes` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`bom_item_id` INT UNSIGNED NOT NULL,
		`name` VARCHAR(60) NOT NULL DEFAULT '',
		`source` VARCHAR(20) NOT NULL DEFAULT 'text',
		`value` VARCHAR(255) NOT NULL DEFAULT '',
		`question_id` INT UNSIGNED NULL DEFAULT NULL,
		`calculation_id` INT UNSIGNED NULL DEFAULT NULL,
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`),
		KEY `bom_item_id` (`bom_item_id`),
		CONSTRAINT `#__configbox_bom_item_attributes_fk_item` FOREIGN KEY (`bom_item_id`) REFERENCES `#__configbox_bom_items` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_item_attributes_fk_question` FOREIGN KEY (`question_id`) REFERENCES `#__configbox_questions` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
		CONSTRAINT `#__configbox_bom_item_attributes_fk_calc` FOREIGN KEY (`calculation_id`) REFERENCES `#__configbox_calculations` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}

// ---------------------------------------------------------------------------------------------
// What keeps a list maintainable: reference configurations with the materials they are SUPPOSED
// to give, and a change log with the before and after of every edit.
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_bom_reference_configs') == false) {

	// `selections` and `expected` are engine-owned JSON. `last_result` is '' | pass | differs | error
	// | stale (stale: an answer the selections name is gone).
	$db->setQuery("
	CREATE TABLE `#__configbox_bom_reference_configs` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`product_id` INT UNSIGNED NOT NULL,
		`title` VARCHAR(255) NOT NULL DEFAULT '',
		`selections` MEDIUMTEXT NULL,
		`expected` MEDIUMTEXT NULL,
		`last_run_at` DATETIME NULL DEFAULT NULL,
		`last_result` VARCHAR(20) NOT NULL DEFAULT '',
		`last_diff` MEDIUMTEXT NULL,
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`),
		KEY `product_id` (`product_id`),
		CONSTRAINT `#__configbox_bom_reference_configs_fk_product` FOREIGN KEY (`product_id`) REFERENCES `#__configbox_products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_bom_changes') == false) {

	// No FK to the product on purpose: the log of a deleted product's list is still a log.
	$db->setQuery("
	CREATE TABLE `#__configbox_bom_changes` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`product_id` INT UNSIGNED NOT NULL,
		`revision` INT UNSIGNED NOT NULL DEFAULT 0,
		`record_type` VARCHAR(30) NOT NULL DEFAULT '',
		`record_id` INT UNSIGNED NOT NULL DEFAULT 0,
		`action` VARCHAR(10) NOT NULL DEFAULT '',
		`summary` VARCHAR(500) NOT NULL DEFAULT '',
		`before` MEDIUMTEXT NULL,
		`after` MEDIUMTEXT NULL,
		`user_id` INT UNSIGNED NULL DEFAULT NULL,
		`changed_at` DATETIME NOT NULL,
		PRIMARY KEY (`id`),
		KEY `product_revision` (`product_id`, `revision`)
	".$tableTail);
	$db->query();

}

// ---------------------------------------------------------------------------------------------
// The product learns the state of its list: draft | active (a draft list freezes nothing onto
// orders), a revision bumped by every change, and the pattern for a readable configuration code.
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'bom_status') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_products` ADD `bom_status` VARCHAR(20) NOT NULL DEFAULT 'draft'");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'bom_revision') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_products` ADD `bom_revision` INT UNSIGNED NOT NULL DEFAULT 0");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'configuration_code_pattern') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_products` ADD `configuration_code_pattern` VARCHAR(255) NOT NULL DEFAULT ''");
	$db->query();
}

// The setting that sends the frozen list to the shop manager: the order status whose manager
// notification carries it as CSV attachments, 0 for never.
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'bom_email_status') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `bom_email_status` INT NOT NULL DEFAULT 0");
	$db->query();
}

// The order status at which the frozen materials are handed to the ERP; 0 for by hand only.
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'bom_push_status') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `bom_push_status` INT NOT NULL DEFAULT 0 AFTER `bom_email_status`");
	$db->query();
}

// ---------------------------------------------------------------------------------------------
// Frozen with the order: one table per document family, because Kenedo has no polymorphic parents.
// Provenance columns carry no FKs - the definition may change or vanish, the order may not.
// ---------------------------------------------------------------------------------------------

$frozenColumns = "
		`bom_item_id` INT UNSIGNED NULL DEFAULT NULL,
		`part_id` INT UNSIGNED NULL DEFAULT NULL,
		`group_title` VARCHAR(255) NOT NULL DEFAULT '',
		`kit_name` VARCHAR(200) NOT NULL DEFAULT '',
		`part_number` VARCHAR(100) NOT NULL DEFAULT '',
		`part_title` VARCHAR(255) NOT NULL DEFAULT '',
		`part_revision` VARCHAR(40) NOT NULL DEFAULT '',
		`part_status` VARCHAR(20) NOT NULL DEFAULT '',
		`source_key` VARCHAR(60) NOT NULL DEFAULT '',
		`external_id` VARCHAR(190) NULL DEFAULT NULL,
		`unit` VARCHAR(20) NOT NULL DEFAULT 'pc',
		`quantity_per_unit` DECIMAL(20,4) NOT NULL DEFAULT 0.0000,
		`quantity` DECIMAL(20,4) NOT NULL DEFAULT 0.0000,
		`cut_pieces` DECIMAL(20,4) NULL DEFAULT NULL,
		`cut_length` DECIMAL(20,4) NULL DEFAULT NULL,
		`cut_width` DECIMAL(20,4) NULL DEFAULT NULL,
		`cut_unit` VARCHAR(10) NOT NULL DEFAULT '',
		`attributes` MEDIUMTEXT NULL,
		`unit_weight` DECIMAL(20,4) NULL DEFAULT NULL,
		`unit_cost` DECIMAL(20,4) NULL DEFAULT NULL,
		`definition_revision` INT UNSIGNED NOT NULL DEFAULT 0,
		`is_finished_item` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`is_manual` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`original_quantity` DECIMAL(20,4) NULL DEFAULT NULL,
		`edited_by` INT UNSIGNED NULL DEFAULT NULL,
		`edited_at` DATETIME NULL DEFAULT NULL,
		`is_removed` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`reason` TEXT NULL,
		`problem` VARCHAR(500) NOT NULL DEFAULT '',
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
";

if (ConfigboxUpdateHelper::tableExists('#__cbcheckout_order_bom_lines') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbcheckout_order_bom_lines` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`order_id` INT UNSIGNED NOT NULL,
		`position_id` INT UNSIGNED NOT NULL,
		".$frozenColumns."
		PRIMARY KEY (`id`),
		KEY `order_id` (`order_id`),
		KEY `position_id` (`position_id`),
		CONSTRAINT `#__cbcheckout_order_bom_lines_fk_position` FOREIGN KEY (`position_id`) REFERENCES `#__cbcheckout_order_positions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}

// Every hand-over of an order's materials to an ERP: which source, when, what came back. One row
// per attempt, so a failed push and its retry are both on record.
if (ConfigboxUpdateHelper::tableExists('#__cbcheckout_order_bom_pushes') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbcheckout_order_bom_pushes` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`order_id` INT UNSIGNED NOT NULL,
		`source_id` INT UNSIGNED NOT NULL,
		`source_title` VARCHAR(255) NOT NULL DEFAULT '',
		`status` VARCHAR(20) NOT NULL DEFAULT 'ok',
		`trigger_kind` VARCHAR(20) NOT NULL DEFAULT 'manual',
		`idempotency_key` VARCHAR(100) NOT NULL DEFAULT '',
		`erp_document_id` VARCHAR(190) NOT NULL DEFAULT '',
		`message` TEXT NULL,
		`pushed_by` INT UNSIGNED NULL DEFAULT NULL,
		`pushed_at` DATETIME NOT NULL,
		PRIMARY KEY (`id`),
		KEY `order_id` (`order_id`),
		KEY `source_id` (`source_id`)
	".$tableTail);
	$db->query();

}

// Outbound webhooks: the subscriptions, and one delivery per event and subscription.
if (ConfigboxUpdateHelper::tableExists('#__configbox_webhooks') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_webhooks` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`title` VARCHAR(255) NOT NULL DEFAULT '',
		`url` VARCHAR(2000) NOT NULL DEFAULT '',
		`secret` VARCHAR(500) NOT NULL DEFAULT '',
		`events` VARCHAR(1000) NOT NULL DEFAULT '',
		`include_materials` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`headers` TEXT NULL,
		`delivery_mode` VARCHAR(20) NOT NULL DEFAULT 'immediate',
		`verify_ssl` TINYINT UNSIGNED NOT NULL DEFAULT 1,
		`is_active` TINYINT UNSIGNED NOT NULL DEFAULT 1,
		`note` TEXT NULL,
		`consecutive_failures` INT UNSIGNED NOT NULL DEFAULT 0,
		`paused_at` DATETIME NULL DEFAULT NULL,
		`last_delivery_at` DATETIME NULL DEFAULT NULL,
		`last_delivery_status` VARCHAR(20) NOT NULL DEFAULT '',
		`created_at` DATETIME NULL DEFAULT NULL,
		`ordering` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`)
	".$tableTail);
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_webhook_deliveries') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_webhook_deliveries` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`webhook_id` INT UNSIGNED NOT NULL,
		`event` VARCHAR(60) NOT NULL DEFAULT '',
		`event_key` VARCHAR(190) NOT NULL DEFAULT '',
		`payload` MEDIUMTEXT NULL,
		`status` VARCHAR(20) NOT NULL DEFAULT 'pending',
		`attempts` INT UNSIGNED NOT NULL DEFAULT 0,
		`next_attempt_at` DATETIME NULL DEFAULT NULL,
		`last_attempt_at` DATETIME NULL DEFAULT NULL,
		`response_status` INT UNSIGNED NULL DEFAULT NULL,
		`response_excerpt` VARCHAR(500) NOT NULL DEFAULT '',
		`created_at` DATETIME NOT NULL,
		`delivered_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `webhook_id` (`webhook_id`),
		KEY `due` (`status`, `next_attempt_at`),
		CONSTRAINT `#__configbox_webhook_deliveries_fk_webhook` FOREIGN KEY (`webhook_id`) REFERENCES `#__configbox_webhooks` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}

// The Commerce 2 order line table exists only where that flow was switched on; the frozen table
// follows it, and the freeze service checks for the table before writing.
if (ConfigboxUpdateHelper::tableExists('#__cbx_order_line') == true
	&& ConfigboxUpdateHelper::tableExists('#__cbx_order_line_bom') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_order_line_bom` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`order_id` INT UNSIGNED NOT NULL,
		`line_id` INT UNSIGNED NOT NULL,
		".$frozenColumns."
		PRIMARY KEY (`id`),
		KEY `order_id` (`order_id`),
		KEY `line_id` (`line_id`),
		CONSTRAINT `#__cbx_order_line_bom_fk_line` FOREIGN KEY (`line_id`) REFERENCES `#__cbx_order_line` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
	".$tableTail);
	$db->query();

}
