<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.325 - the configurator page layout (ConfigboxPageLayout).
 *
 *   #__configbox_products.page_layout  the product's layout as JSON: a preset by name, or a custom
 *                                      arrangement per screen size. '' or NULL: the store's default.
 *   #__configbox_config.page_layout    the store's default layout. '' or NULL: the standard preset -
 *                                      the arrangement every configurator page had before.
 *
 * An empty value means exactly the page as it was. Both nullable (a row inserted around the model keeps
 * working), text columns spelled out to the store's collation. Existing rows get '' - what the form
 * writes for "store default" / "standard": left at NULL, the first Apply that changes nothing would
 * still rewrite the column (no-op-save.spec.ts). Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

$definition = "TEXT CHARACTER SET ".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE ".ConfigboxUpdateHelper::TARGET_COLLATION." NULL DEFAULT NULL";

foreach (array('#__configbox_products', '#__configbox_config') as $table) {
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, 'page_layout') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `page_layout` ".$definition);
		$db->query();
	}
}

foreach (array('#__configbox_products', '#__configbox_config') as $table) {
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, 'page_layout')) {
		$db->setQuery("UPDATE `".$table."` SET `page_layout` = '' WHERE `page_layout` IS NULL");
		$db->query();
	}
}

// The product records and the settings are cached with their columns
ConfigboxCacheHelper::purgeCache();
