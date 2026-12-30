<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * An index on `created_at` of the Commerce quotes and orders.
 *
 * The dashboard's Commerce panel (ConfigboxCommerce2Dashboard) adds up quotes and orders per store
 * day over the last 24 months on every visit: `WHERE created_at >= ... AND created_at < ...`. Without
 * an index that reads every document the store ever had; with it, only those of the period.
 *
 * Idempotent: guarded by keyExists.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

foreach (array('#__cbx_quote' => 'idx_quote_created_at', '#__cbx_order' => 'idx_order_created_at') as $table => $key) {
	if (ConfigboxUpdateHelper::tableFieldExists($table, 'created_at') && ConfigboxUpdateHelper::keyExists($table, $key) == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD KEY `".$key."` (`created_at`)");
		$db->query();
	}
}
