<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.820 - delivery methods in the Commerce checkout, second part (Rovexo\CbxCore\Sales\Delivery).
 *
 * - Settings: `checkout_delivery_none` - what the checkout does when no method fits the delivery address:
 *   'quote' (the default, as it was: the order cannot be placed, a quote request and the contact link are offered)
 *   or 'later' (the order is taken without a delivery line and the buyer is told the cost later).
 * - Orders: `delivery_key` and `delivery_title` - the delivery the order was placed with, for the orders list's
 *   column "Delivery" and its filter: the chosen option's key ('method-<id>', 'custom', a store source's own),
 *   'later' for an order whose delivery cost is told later, NULL for an order without a delivery; and the method's
 *   title as it was chosen. Both are a copy of what the order's delivery line keeps (its `product_snapshot`).
 *   Orders that have a delivery line already get the two values from it.
 *
 * Nothing changes for a store until the switch `checkout_delivery_methods` is on. Can run again: each column and
 * the key are added only where they are missing, and only orders without a value are filled.
 *
 * (Numbered against every branch and worktree on 2026-12-26: the highest was 3.8.810.)
 */

$db = KenedoPlatform::getDb();

$text = "CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";

$tables = array(
	'#__cbx_config' => array(
		'checkout_delivery_none' => "VARCHAR(16) ".$text." NOT NULL DEFAULT 'quote'",
	),
	'#__cbx_order' => array(
		'delivery_key'   => "VARCHAR(64) ".$text." NULL DEFAULT NULL",
		'delivery_title' => "VARCHAR(255) ".$text." NULL DEFAULT NULL",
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
	if ($table === '#__cbx_order' && ConfigboxUpdateHelper::keyExists($table, 'idx_order_delivery_key') == false) {
		// The orders list filters by it
		$add[] = "ADD KEY `idx_order_delivery_key` (`delivery_key`)";
	}
	if ($add) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $add));
		$db->query();
	}
}

// Orders placed with a delivery method before this update: the key and the title from their delivery line. Few
// rows (the delivery methods are new with 3.8.810), so one read and one statement per chunk of orders.
$db->setQuery("SELECT l.`order_id`, l.`product_snapshot`
	FROM `#__cbx_order_line` AS l
	JOIN `#__cbx_order` AS o ON o.`id` = l.`order_id`
	WHERE l.`line_kind` = 'delivery' AND o.`delivery_key` IS NULL
	ORDER BY l.`order_id`, l.`id`");
$lines = $db->loadObjectList();

$values = array();
foreach ($lines ? $lines : array() as $line) {
	$orderId = (int) $line->order_id;
	if (isset($values[$orderId])) {
		continue;
	}
	$snapshot = json_decode((string) $line->product_snapshot, true);
	if (!is_array($snapshot)) {
		$snapshot = array();
	}
	$title = !empty($snapshot['methodTitle']) ? (string) $snapshot['methodTitle'] : (isset($snapshot['title']) ? (string) $snapshot['title'] : '');
	$key = !empty($snapshot['deliveryKey']) ? (string) $snapshot['deliveryKey'] : 'custom';
	$values[$orderId] = array('key' => mb_substr($key, 0, 64), 'title' => mb_substr($title, 0, 255));
}

foreach (array_chunk($values, 200, true) as $chunk) {
	$keys = '';
	$titles = '';
	foreach ($chunk as $orderId => $value) {
		$keys .= " WHEN ".(int) $orderId." THEN '".$db->getEscaped($value['key'])."'";
		$titles .= " WHEN ".(int) $orderId." THEN '".$db->getEscaped($value['title'])."'";
	}
	$db->setQuery("UPDATE `#__cbx_order`
		SET `delivery_key` = CASE `id`".$keys." END, `delivery_title` = CASE `id`".$titles." END
		WHERE `id` IN (".implode(',', array_map('intval', array_keys($chunk))).")");
	$db->query();
}

// The settings are remembered with their columns
ConfigboxCacheHelper::purgeCache();
