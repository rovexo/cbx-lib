<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Reliable "last changed" times on quotes, orders and their lines.
 *
 * From this version every change to a quote, an order or one of their lines stamps `updated_at`
 * (ConfigboxCommerceTouch). This script brings the times already stored in line with that:
 *
 * 1. A line or document without `updated_at` gets its `created_at`.
 * 2. A quote or order whose `updated_at` is older than something that demonstrably happened to it
 *    (prices released, approval asked or decided, the store's approval, an agent's order, paid) gets
 *    the latest of those times - before this version most of those writes did not stamp it, so sample
 *    data and real documents alike looked unchanged since they were made. Only ever moves a time
 *    forward to a time already stored on the row, never to "now".
 * 3. An index on `updated_at` of quotes and orders, for "what changed since" queries.
 *
 * `updated_at` stays NULLable: an insert from code outside this component (a host platform's order
 * placer, a customization) that leaves the column out must not start failing. ConfigBox's own inserts
 * all set it.
 *
 * Idempotent: every UPDATE only touches rows it would change; indexes guarded by keyExists.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

// 1. Never NULL where the record knows when it was made.
foreach (array('#__cbx_quote', '#__cbx_quote_line', '#__cbx_order', '#__cbx_order_line') as $table) {
	if (ConfigboxUpdateHelper::tableFieldExists($table, 'updated_at') && ConfigboxUpdateHelper::tableFieldExists($table, 'created_at')) {
		$db->setQuery("UPDATE `".$table."` SET `updated_at` = `created_at` WHERE `updated_at` IS NULL AND `created_at` IS NOT NULL");
		$db->query();
	}
}

// 2. Not older than the document's own history.
$events = array(
	'#__cbx_quote' => array('released_at', 'approval_requested_at', 'approval_decided_at', 'store_approval_requested_at', 'store_approval_decided_at', 'agent_accepted_at'),
	'#__cbx_order' => array('paid_on', 'store_approval_decided_at'),
);

foreach ($events as $table => $columns) {

	if (ConfigboxUpdateHelper::tableFieldExists($table, 'updated_at') == false) {
		continue;
	}

	$existing = ConfigboxUpdateHelper::getColumnNames($table);
	$parts = array('`updated_at`');

	foreach ($columns as $column) {
		if (isset($existing[$column])) {
			// GREATEST() is NULL as soon as one argument is - an event that never happened counts as
			// the current time.
			$parts[] = "COALESCE(`".$column."`, `updated_at`)";
		}
	}

	if (count($parts) < 2) {
		continue;
	}

	$latest = "GREATEST(".implode(', ', $parts).")";
	$db->setQuery("UPDATE `".$table."` SET `updated_at` = ".$latest." WHERE `updated_at` IS NOT NULL AND ".$latest." > `updated_at`");
	$db->query();
}

// 3. "Changed since" lookups.
if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', 'updated_at') && !ConfigboxUpdateHelper::keyExists('#__cbx_quote', 'idx_quote_updated_at')) {
	$db->setQuery("ALTER TABLE `#__cbx_quote` ADD INDEX `idx_quote_updated_at` (`updated_at`)");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'updated_at') && !ConfigboxUpdateHelper::keyExists('#__cbx_order', 'idx_order_updated_at')) {
	$db->setQuery("ALTER TABLE `#__cbx_order` ADD INDEX `idx_order_updated_at` (`updated_at`)");
	$db->query();
}
