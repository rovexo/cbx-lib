<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.810 - delivery methods in the Commerce checkout (Rovexo\CbxCore\Sales\Delivery).
 *
 * - Settings: `checkout_delivery_methods` (the switch "Offer delivery methods in the checkout", off) and
 *   `checkout_delivery_preselect` (which method is chosen at first: cheapest | first | none).
 * - Shipping methods: `is_pickup` and `pickup_address`. The note for the buyer and the opening note are
 *   translatable texts (string types 48 and 49), so they are no columns.
 * - Quote and order lines: `line_kind` - NULL for a product's line, 'delivery' for the delivery line the freeze
 *   (or the person pricing a quote) writes. The line's `product_snapshot` keeps the method as it was chosen.
 *
 * Nothing changes for a store until the switch is on. Can run again: each column is added only where it is missing.
 *
 * (Numbered against every branch and worktree on 2026-12-26: the highest was 3.8.800.)
 */

$db = KenedoPlatform::getDb();

$text = "CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";

$tables = array(
	'#__cbx_config' => array(
		'checkout_delivery_methods'   => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
		'checkout_delivery_preselect' => "VARCHAR(16) ".$text." NOT NULL DEFAULT 'cheapest'",
	),
	'#__cbx_shipping_methods' => array(
		'is_pickup'      => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
		'pickup_address' => "VARCHAR(500) ".$text." NULL DEFAULT NULL",
	),
	'#__cbx_quote_line' => array(
		'line_kind' => "VARCHAR(16) ".$text." NULL DEFAULT NULL",
	),
	'#__cbx_order_line' => array(
		'line_kind' => "VARCHAR(16) ".$text." NULL DEFAULT NULL",
	),
);

// One ALTER per table
foreach ($tables as $table => $columns) {
	$add = array();
	foreach ($columns as $name => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $name) == false) {
			$add[] = "ADD `".$name."` ".$definition;
		}
	}
	if ($add) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $add));
		$db->query();
	}
}

// The shipping methods are remembered with their columns
ConfigboxCacheHelper::purgeCache();
