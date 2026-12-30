<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.963 - who set the store's own price of a line and who wrote the internal note of a quote, where the back office
 * has users of its own (Magento):
 *
 *   cbx_quote_line.approver_price_in_back_office  1 when approver_price_by_user_id is a back-office user (Magento's
 *   cbx_order_line.approver_price_in_back_office  admin user), 0 when it is a website account, NULL from before.
 *   cbx_quote.internal_note_in_back_office        The same for internal_note_updated_by_user_id.
 *
 * The names are looked up accordingly (Rovexo\CbxCore\Pricing\QuotePricing\PricerNames).
 *
 * Idempotent: each column is added only when it is missing.
 */
$db = KenedoPlatform::getDb();

$columns = array(
	array('#__cbx_quote_line', 'approver_price_in_back_office', 'approver_price_by_user_id'),
	array('#__cbx_order_line', 'approver_price_in_back_office', 'approver_price_by_user_id'),
	array('#__cbx_quote', 'internal_note_in_back_office', 'internal_note_updated_by_user_id'),
);

foreach ($columns as list($table, $column, $after)) {

	if (ConfigboxUpdateHelper::tableExists($table) == false || ConfigboxUpdateHelper::tableFieldExists($table, $column)) {
		continue;
	}

	$db->setQuery("ALTER TABLE `".$table."` ADD `".$column."` TINYINT(1) UNSIGNED NULL DEFAULT NULL AFTER `".$after."`");
	$db->query();
}
