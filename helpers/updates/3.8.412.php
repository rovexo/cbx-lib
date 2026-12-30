<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.412 - The buyer reference for e-invoices (compliance wave, package E).
 *
 * `buyer_reference` (EN 16931 BT-10; for German public-sector buyers the Leitweg-ID that XRechnung requires) on the
 * customer (#__cbx_party), on the customer's company (#__cbx_company) - both editable by the store and by the customer
 * in the customer area - and on the Commerce order (#__cbx_order), where the store can set or change it for one order.
 * The invoice takes the order's, else the customer's, else the company's. Nullable, empty for every existing record.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

foreach (array('#__cbx_party', '#__cbx_company', '#__cbx_order') as $table) {
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, 'buyer_reference') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `buyer_reference` VARCHAR(255) NULL DEFAULT NULL");
		$db->query();
	}
}
