<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.327 - drops `pm_regular_show_cart_button` and `pm_recurring_show_cart_button` from the products and
 * the settings. The overview lost its own cart buttons with the storefront design (the price bar and
 * the last page carry the finish buttons), so nothing read them any more. Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

foreach (array('#__configbox_products', '#__configbox_config') as $table) {
	foreach (array('pm_regular_show_cart_button', 'pm_recurring_show_cart_button') as $column) {
		if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, $column)) {
			$db->setQuery("ALTER TABLE `".$table."` DROP COLUMN `".$column."`");
			$db->query();
		}
	}
}

ConfigboxCacheHelper::purgeCache();
