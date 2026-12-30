<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Line prices in three layers, and the quote discount (ConfigboxLinePrices, ConfigboxDocumentDiscount).
 *
 * PER LINE (cbx_quote_line and cbx_order_line - an order line is a verbatim copy of its quote line), all
 * nullable, money DECIMAL(20,4) in the document's currency:
 *   LIST      what the product's pricing calculated, frozen with the line and never overwritten
 *             (the unit is the existing `unit_price_net`)
 *               list_line_net, list_tax_amount, list_line_gross
 *   APPROVER  the price a pricer, approver or administrator set (the unit is the existing
 *             `price_override_net`)
 *               approver_line_net, approver_tax_amount, approver_line_gross,
 *               approver_price_by_user_id, approver_price_at
 *   PARTNER   what the sales partner charges its customer (the unit is the existing
 *             `partner_unit_price_net`)
 *               partner_line_net, partner_tax_amount, partner_line_gross,
 *               partner_price_by_party_id, partner_price_at
 * `line_total_net` / `taxable_amount` / `tax_amount` keep meaning what the store charges for the line
 * (approver price, else list) - every total, the tax per rate, the discount, the order and the invoice read
 * them unchanged.
 *
 * PER DOCUMENT (cbx_quote and cbx_order):
 *   list_total_net, list_total_tax, list_total_gross   the lines at list prices (before any discount)
 *   partner_total_tax, partner_total_gross             next to the existing partner_total_net
 *   cart_discount                                      the customer-group discount the cart carried
 *   discount_pct (order only - the quote has it)       the quote's own discount in percent
 * The document's discount is cart_discount + discount_pct of the lines' net.
 *
 * SETTINGS: #__configbox_groups.partner_line_prices and #__cbx_company.partner_line_prices
 * (inherit | allow | deny, NULL = inherit) - with the store setting `partner_line_prices` in the Commerce
 * settings store, whether a sales partner may set what it charges its customers.
 *
 * BACKFILL (rows whose list_line_net is NULL only):
 *   - the list layer from unit_price_net x quantity where the store set a price (release() overwrote the
 *     line's totals), else from the line's own totals; tax at the line's frozen rate, none where the line
 *     carries none;
 *   - the approver layer where price_override_net is set: the line's totals ARE the approver's; who and
 *     when from the quote's release;
 *   - the partner layer where partner_unit_price_net is set, at max(partner, store) as the customer copy
 *     always printed it;
 *   - cart_discount = total_discount (no quote discount was ever applied before this version).
 * No total of an existing document changes.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_quote_line') == false || ConfigboxUpdateHelper::tableExists('#__cbx_order_line') == false) {
	return;
}

// --- Line columns -----------------------------------------------------------------------------------------
$lineColumns = array(
	'list_line_net'             => "DECIMAL(20,4) NULL DEFAULT NULL",
	'list_tax_amount'           => "DECIMAL(20,4) NULL DEFAULT NULL",
	'list_line_gross'           => "DECIMAL(20,4) NULL DEFAULT NULL",
	'approver_line_net'         => "DECIMAL(20,4) NULL DEFAULT NULL",
	'approver_tax_amount'       => "DECIMAL(20,4) NULL DEFAULT NULL",
	'approver_line_gross'       => "DECIMAL(20,4) NULL DEFAULT NULL",
	'approver_price_by_user_id' => "INT UNSIGNED NULL DEFAULT NULL",
	'approver_price_at'         => "DATETIME NULL DEFAULT NULL",
	'partner_line_net'          => "DECIMAL(20,4) NULL DEFAULT NULL",
	'partner_tax_amount'        => "DECIMAL(20,4) NULL DEFAULT NULL",
	'partner_line_gross'        => "DECIMAL(20,4) NULL DEFAULT NULL",
	'partner_price_by_party_id' => "INT UNSIGNED NULL DEFAULT NULL",
	'partner_price_at'          => "DATETIME NULL DEFAULT NULL",
);

foreach (array('#__cbx_quote_line', '#__cbx_order_line') as $table) {
	$adds = array();
	foreach ($lineColumns as $column => $type) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
			$adds[] = "ADD `".$column."` ".$type;
		}
	}
	// One ALTER per table, not per column.
	if ($adds) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $adds));
		$db->query();
	}
}

// --- Document columns -------------------------------------------------------------------------------------
$docColumns = array(
	'list_total_net'      => "DECIMAL(20,4) NULL DEFAULT NULL",
	'list_total_tax'      => "DECIMAL(20,4) NULL DEFAULT NULL",
	'list_total_gross'    => "DECIMAL(20,4) NULL DEFAULT NULL",
	'partner_total_tax'   => "DECIMAL(20,4) NULL DEFAULT NULL",
	'partner_total_gross' => "DECIMAL(20,4) NULL DEFAULT NULL",
	'cart_discount'       => "DECIMAL(20,4) NULL DEFAULT NULL",
	'discount_pct'        => "DECIMAL(5,2) NULL DEFAULT NULL",
);

foreach (array('#__cbx_quote', '#__cbx_order') as $table) {
	$adds = array();
	foreach ($docColumns as $column => $type) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
			$adds[] = "ADD `".$column."` ".$type;
		}
	}
	if ($adds) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $adds));
		$db->query();
	}
}

// --- The partner price setting on customer groups and companies -----------------------------------------
foreach (array('#__configbox_groups', '#__cbx_company') as $table) {
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, 'partner_line_prices') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `partner_line_prices` VARCHAR(16) NULL DEFAULT 'inherit'");
		$db->query();
	}
}

// --- Backfill: the list layer -----------------------------------------------------------------------------
foreach (array('#__cbx_quote_line', '#__cbx_order_line') as $table) {

	$db->setQuery("UPDATE `".$table."` SET
			`list_line_net` = IF(`price_override_net` IS NULL, `line_total_net`, ROUND(`unit_price_net` * `quantity`, 4))
		WHERE `list_line_net` IS NULL");
	$db->query();

	$db->setQuery("UPDATE `".$table."` SET
			`list_tax_amount` = IF(`price_override_net` IS NULL, `tax_amount`, IF(`tax_amount` = 0, 0, ROUND(`list_line_net` * `tax_rate` / 100, 4)))
		WHERE `list_tax_amount` IS NULL");
	$db->query();

	$db->setQuery("UPDATE `".$table."` SET `list_line_gross` = `list_line_net` + `list_tax_amount` WHERE `list_line_gross` IS NULL");
	$db->query();

	// The approver layer: a line the store gave its own price.
	$db->setQuery("UPDATE `".$table."` SET
			`approver_line_net` = `line_total_net`,
			`approver_tax_amount` = `tax_amount`,
			`approver_line_gross` = `line_total_net` + `tax_amount`
		WHERE `price_override_net` IS NOT NULL AND `approver_line_net` IS NULL");
	$db->query();

	// The partner layer, at the price the customer copy printed: never below the store's.
	$db->setQuery("UPDATE `".$table."` SET
			`partner_line_net` = ROUND(GREATEST(`partner_unit_price_net`, COALESCE(`price_override_net`, `unit_price_net`)) * `quantity`, 4),
			`partner_price_at` = `updated_at`
		WHERE `partner_unit_price_net` IS NOT NULL AND `partner_line_net` IS NULL");
	$db->query();

	$db->setQuery("UPDATE `".$table."` SET
			`partner_tax_amount` = IF(`tax_amount` = 0, 0, ROUND(`partner_line_net` * `tax_rate` / 100, 4)),
			`partner_line_gross` = `partner_line_net` + IF(`tax_amount` = 0, 0, ROUND(`partner_line_net` * `tax_rate` / 100, 4))
		WHERE `partner_line_net` IS NOT NULL AND `partner_tax_amount` IS NULL");
	$db->query();
}

// Who set the approver prices, and when: the quote's release (an order's lines through their quote line).
$db->setQuery("UPDATE `#__cbx_quote_line` AS l JOIN `#__cbx_quote` AS q ON q.`id` = l.`quote_id`
	SET l.`approver_price_at` = COALESCE(q.`released_at`, l.`updated_at`), l.`approver_price_by_user_id` = q.`released_by_user_id`
	WHERE l.`approver_line_net` IS NOT NULL AND l.`approver_price_at` IS NULL");
$db->query();

$db->setQuery("UPDATE `#__cbx_order_line` AS ol JOIN `#__cbx_quote_line` AS ql ON ql.`id` = ol.`origin_line_item_id`
	SET ol.`approver_price_at` = ql.`approver_price_at`, ol.`approver_price_by_user_id` = ql.`approver_price_by_user_id`
	WHERE ol.`approver_line_net` IS NOT NULL AND ol.`approver_price_at` IS NULL");
$db->query();

// --- Backfill: the documents ------------------------------------------------------------------------------
foreach (array('#__cbx_quote' => array('#__cbx_quote_line', 'quote_id'), '#__cbx_order' => array('#__cbx_order_line', 'order_id')) as $docTable => $line) {

	$db->setQuery("UPDATE `".$docTable."` AS d JOIN (
			SELECT `".$line[1]."` AS `doc_id`, SUM(`list_line_net`) AS `net`, SUM(`list_tax_amount`) AS `tax`
			FROM `".$line[0]."` GROUP BY `".$line[1]."`
		) AS s ON s.`doc_id` = d.`id`
		SET d.`list_total_net` = s.`net`, d.`list_total_tax` = s.`tax`, d.`list_total_gross` = s.`net` + s.`tax`
		WHERE d.`list_total_net` IS NULL");
	$db->query();

	$db->setQuery("UPDATE `".$docTable."` AS d JOIN (
			SELECT `".$line[1]."` AS `doc_id`, SUM(COALESCE(`partner_tax_amount`, `tax_amount`)) AS `tax`
			FROM `".$line[0]."` GROUP BY `".$line[1]."`
		) AS s ON s.`doc_id` = d.`id`
		SET d.`partner_total_tax` = s.`tax`, d.`partner_total_gross` = d.`partner_total_net` + s.`tax`
		WHERE d.`partner_total_net` IS NOT NULL AND d.`partner_total_tax` IS NULL");
	$db->query();

	$db->setQuery("UPDATE `".$docTable."` SET `cart_discount` = `total_discount` WHERE `cart_discount` IS NULL");
	$db->query();
}

// A quote discount entered before this version was never applied: say which quotes carry one - it applies
// from their next change of prices on.
$db->setQuery("SELECT `quote_number` FROM `#__cbx_quote` WHERE `discount_pct` IS NOT NULL AND `discount_pct` <> 0");
$pending = $db->loadResultList();
if ($pending) {
	KLog::log('3.8.205: these quotes have a discount percentage that was never applied; it applies from their next price change on: '.implode(', ', $pending), 'warning');
}
